# LastUnit

**Diseño propuesto.**

API de pedidos, inventario, pagos simulados y seguimiento de envíos con **Laravel 13, PHP 8.5 y PostgreSQL**. Pedidos toma el precio del catálogo en PostgreSQL y lo guarda en USD al aceptar la compra.

## Cómo funciona una compra

La **Saga** es el proceso que coordina una compra entre Pedidos, Inventario y Pagos. Pedidos guarda en qué paso va y decide qué hacer cuando recibe el resultado. Cada servicio hace su parte en su propia base de datos.

1. **Pedidos** toma los precios del catálogo y guarda el pedido y la instrucción para reservar stock en una misma transacción. La instrucción queda en el **outbox**, una bandeja de salida en PostgreSQL. La API devuelve `202 Accepted` y la compra sigue en segundo plano.
2. **Inventario** aparta las unidades. Si falta stock de algún ítem, revierte las reservas de ese intento y avisa a Pedidos.
3. Si se reservó todo, **Pedidos** le pide a **Pagos** que cobre el total en la moneda guardada en el pedido.
4. Si el cobro sale bien, **Pedidos** le pide a **Inventario** que descuente las unidades apartadas. Cuando Inventario confirma el descuento, Pedidos confirma el pedido y publica el evento que usa Envíos para preparar el envío.

Por ejemplo, si comprás la última unidad y el pago se rechaza, la Saga pide liberar la reserva para que otra persona pueda comprarla. A esa acción correctiva se le llama **compensación**.

## Arquitectura

```mermaid
flowchart TB
    K["Keycloak"] -->|"Emite token de acceso"| C["Cliente de la API"]
    C -->|"API key y token de acceso"| KG["Kong Gateway"]
    KG -->|"Productos y pedidos"| O["Pedidos y Catálogo"]
    KG -->|"Seguimiento de envíos"| S["Envíos"]
    O --> OD[("PostgreSQL de Pedidos")]
    O <-->|"Comandos y eventos"| B["RabbitMQ con reintentos y DLQ"]

    B <-->|"Reservas de stock"| I["Inventario"]
    B <-->|"Cargos y reembolsos"| P["Pagos"]
    B -->|"OrderConfirmed"| S
    I --> IDB[("PostgreSQL de Inventario")]
    P --> PDB[("PostgreSQL de Pagos")]
    S --> SDB[("PostgreSQL de Envíos")]
    P -->|"HTTP con clave idempotente"| G["Pasarela simulada"]
    G --> GDB[("PostgreSQL de la pasarela")]

    O -.->|"Jobs de reportes opcionales"| R[("Redis de reportes")]
    H["Workers de Horizon"] -->|"Consumen jobs"| R
    H -->|"Leen pedidos"| OD
```

Los servicios de negocio y la pasarela simulada son aplicaciones Laravel con su propia base lógica de PostgreSQL. **Kong Gateway es el punto de entrada de negocio para Pedidos y Envíos**. Las aplicaciones, sus rutas internas y las sondas se alcanzan desde la red privada.

| Componente | Responsabilidad |
| --- | --- |
| **Kong Gateway** | Enruta las solicitudes, valida la API key de la integración y aplica su cuota compartida. |
| **Pedidos y Catálogo** | Expone la API, mantiene el catálogo y coordina el flujo de compra. |
| **Inventario** | Reserva, consume y libera unidades de stock. |
| **Pagos** | Solicita cargos y reembolsos y registra su resultado. |
| **Pasarela simulada** | Guarda el efecto de cada cargo o reembolso por clave de operación. |
| **Envíos** | Crea un envío simulado por pedido confirmado y permite consultar su estado. |

## API

| Ruta | Servicio | Comportamiento |
| --- | --- | --- |
| `GET /api/v1/products` | Pedidos | Lista los productos activos y sus precios. |
| `POST /api/v1/orders` | Pedidos | Recibe ítems con `sku` y `quantity`. Requiere `Idempotency-Key` y devuelve `202 Accepted` con la ruta pública `/api/v1/orders/{orderId}` en `Location`. |
| `GET /api/v1/orders/{orderId}` | Pedidos | Devuelve el estado del pedido y el motivo de rechazo, si corresponde. |
| `GET /api/v1/orders?cursor=...` | Pedidos | Lista los pedidos del usuario con paginación. |
| `GET /api/v1/shipments?orderId=...` | Envíos | Requiere `orderId`. Devuelve una lista con el envío del cliente si está registrado. Mientras se crea, devuelve una lista vacía. |
| `GET /api/v1/health` | Pedidos, sonda interna | Devuelve `200 OK` con `{"status":"ok"}` si Pedidos puede consultar PostgreSQL. Si falla la comprobación, devuelve `503 Service Unavailable` con `{"status":"unavailable"}`. |

Los estados del pedido son `PENDING` (en proceso), `CONFIRMED` (confirmado), `REJECTED` (rechazado) y `UNDER_REVIEW` (a la espera de un resultado o de intervención).

### Reintentos al crear un pedido

La cabecera `Idempotency-Key` permite repetir un `POST` sin crear otro pedido. La clave se guarda por cliente junto con los ítems, ordenados por SKU. Cada SKU puede aparecer una sola vez y su cantidad debe ser un entero positivo.

Pedidos valida la estructura de los ítems y busca la clave antes de consultar el catálogo. Si la clave ya existe, compara los SKU y las cantidades, sin importar el orden. Si coinciden, devuelve el mismo `202` y la misma ruta en `Location`, incluso si cambió el precio o se desactivó un SKU. Si los ítems difieren, devuelve `409 Conflict`. Si la clave es nueva, valida los SKU activos y guarda los precios vigentes.

Si llegan dos solicitudes a la vez con la misma clave del mismo cliente, la restricción de unicidad permite guardar un solo pedido y su comando inicial. La otra solicitud compara sus ítems con los del pedido guardado y responde con la misma regla.

### API Gateway

Kong se ejecuta en Docker Compose en modo declarativo DB-less y carga `kong.yml`. Enruta `/api/v1/products` y `/api/v1/orders` a Pedidos y `/api/v1/shipments` a Envíos. Conserva la ruta con `strip_path: false`.

**Key Auth** valida la API key de la integración en la cabecera `apikey`. **Rate Limiting** se configura una vez, con alcance global y `limit_by: consumer`, para que Pedidos y Envíos compartan la cuota de esa integración. La prueba de cuota usa una instancia con `policy: local` y cinco solicitudes por minuto. Con varias réplicas de Kong, `policy: redis` permite compartir el contador.

Pedidos limita la creación de pedidos por cliente y responde `429 Too Many Requests` al superar el límite. Las réplicas comparten el contador.

Kubernetes usa `GET /api/v1/health` como sonda de disponibilidad de Pedidos desde la red interna. RabbitMQ tiene su propio monitoreo porque Pedidos guarda el trabajo pendiente en el outbox durante las caídas del broker.

## Qué pasa si un paso falla

El pedido comienza como `PENDING`. Pedidos guarda el paso activo, su identificador (`operationId`) y el plazo para recibir su resultado. Antes de aplicar un resultado, bloquea el registro de la Saga y verifica que coincida con el paso y el identificador activos. Actualiza el pedido y, si corresponde, guarda el siguiente comando en la misma transacción.

| Si ocurre esto | La Saga responde así |
| --- | --- |
| Stock insuficiente | Marca el pedido como `REJECTED`. |
| Pago rechazado definitivamente | Pide liberar la reserva y marca `REJECTED` al recibir `InventoryReleased`. |
| Consumo de stock rechazado definitivamente después del cargo | Pide un reembolso completo. Cuando se confirma, pide liberar la reserva. Marca `REJECTED` al recibir `InventoryReleased`. |
| Reembolso rechazado definitivamente | Registra el rechazo, cierra ese paso, mantiene la reserva y deriva el pedido a un operador como `UNDER_REVIEW`. |
| Liberación de la reserva rechazada definitivamente | Registra el rechazo, cierra ese paso y deriva el pedido a un operador como `UNDER_REVIEW`. |
| Resultado incierto | Mantiene el paso activo. Si hay una reserva activa, el stock sigue apartado hasta aclarar el resultado. |

### Cuando falta un resultado

El plazo empieza cuando Pedidos guarda el comando del paso en el outbox. Si pasan **dos minutos** sin resultado, el pedido pasa a `UNDER_REVIEW` y Laravel Scheduler consulta a Inventario o Pagos mediante `GET /internal/v1/operations/{operationId}`.

| Respuesta de la consulta | Qué hace Pedidos |
| --- | --- |
| `200` con resultado definitivo | Aplica la misma transición que con un evento de RabbitMQ. |
| `404` | La operación todavía no está registrada. El comando puede seguir en el outbox o en RabbitMQ. Pedidos mantiene el paso activo y vuelve a consultar. |
| `200` con operación pendiente o consulta fallida | Mantiene el paso activo y vuelve a consultar. |

Si las **tres consultas, una por minuto**, se agotan sin resultado definitivo, Pedidos avisa a un operador. El paso sigue activo y puede recibir un resultado tardío. Si ese resultado inicia otro paso, el pedido vuelve a `PENDING`. El plazo, la frecuencia y la cantidad de consultas son configurables.

El operador revisa el outbox, RabbitMQ y el servicio que ejecuta la operación. Si el comando todavía está en el outbox, su publicación se reintenta automáticamente. Si hay que reenviar un comando que ya salió, el operador usa el mensaje original con el mismo `messageId` y `operationId`.

Si un reembolso o una liberación fue rechazado definitivamente, el operador revisa el cargo y la reserva y registra la incidencia. Repetir la operación devuelve el rechazo registrado. Para cerrar el pedido como `REJECTED`, se debe verificar que el pedido ya no tenga stock reservado o consumido y que cualquier cargo se haya reembolsado. El mecanismo de corrección manual queda por definir.

### Cuando Pagos pierde contacto con la pasarela

Pagos registra el cargo o reembolso como pendiente en la misma transacción que el registro de recepción del mensaje. Su worker llama a la pasarela con Laravel HTTP Client usando `operationId` como clave idempotente. Tras un corte o un reinicio, consulta a la pasarela por esa clave usando `GET /internal/v1/operations/{operationId}`. Si recibe `404`, vuelve a pedir la operación con la misma clave. Cuando obtiene un resultado definitivo, lo guarda junto con el evento en el outbox.

## Seguimiento de envíos

Al marcar el pedido como `CONFIRMED`, Pedidos guarda `OrderConfirmed` (versión 1) en el outbox dentro de la misma transacción. El evento lleva `orderId` y `customerId`. **Envíos** lo recibe de RabbitMQ, guarda el envío como `PREPARING` junto con el registro de recepción y confirma el mensaje después de guardar ambos. Un comando Artisan simula el avance a `IN_TRANSIT` y `DELIVERED`.

## Mensajería

- Los mensajes se versionan con JSON Schema y llevan `type`, `version`, `orderId` y `messageId`. El `messageId` identifica cada mensaje y se conserva al reenviarlo. Los comandos y resultados de la Saga llevan también `operationId`, que identifica el paso lógico y se conserva en sus reintentos.
- Cada servicio que emite mensajes guarda su cambio y el mensaje de **outbox** en la misma transacción. Un relé Artisan publica mensajes persistentes en colas durables con `php-amqplib`. Publica con `mandatory` para que RabbitMQ devuelva con `basic.return` los mensajes sin destino. El relé marca un mensaje como publicado cuando recibe la confirmación de RabbitMQ y no recibe esa devolución.
- RabbitMQ puede entregar un mensaje más de una vez. El consumidor guarda el `messageId` en su **inbox**, un registro de mensajes recibidos, en la misma transacción que el cambio. Confirma la entrega después del commit. El `operationId` evita repetir el efecto si el mismo comando llega con otro ID de mensaje.
- Los fallos transitorios se reintentan con espera y un límite de intentos. Los mensajes que agotan los intentos pasan a la **DLQ**, una cola de mensajes fallidos. El reenvío conserva los identificadores originales y queda registrado para auditoría.

### Contratos de la Saga

| Comando de Pedidos | Receptor | Datos de la operación | Resultados |
| --- | --- | --- | --- |
| `ReserveInventory` | Inventario | Ítems con `sku` y `quantity` | `InventoryReserved`, `InventoryRejected` |
| `ChargePayment` | Pagos | `amountMinor` y `currency` | `PaymentCharged`, `PaymentDeclined` |
| `CommitInventory` | Inventario | Reserva asociada al `orderId` | `InventoryCommitted`, `InventoryCommitRejected` |
| `RefundPayment` | Pagos | `chargeOperationId` del cargo confirmado | `PaymentRefunded`, `PaymentRefundRejected` |
| `ReleaseInventory` | Inventario | Reserva asociada al `orderId` | `InventoryReleased`, `InventoryReleaseRejected` |

Inventario reserva todos los ítems en una transacción. Solo actualiza un SKU si hay unidades suficientes. Si falta stock, revierte los cambios de stock con un punto de guardado y guarda `InventoryRejected` en el outbox de esa transacción.

Si se rechaza el consumo de una reserva activa, la reserva se puede liberar después. Si ya fue liberada, Inventario confirma ese resultado sin volver a incrementar el stock. Si la reserva no existe o ya fue consumida, registra `InventoryReleaseRejected`.

### Unicidad en PostgreSQL

- **Pedidos** usa `UNIQUE (customer_id, idempotency_key)`.
- **Cada consumidor** usa `UNIQUE (consumer_name, message_id)` en su inbox.
- **Inventario** usa `UNIQUE (order_id)` en reservas y `UNIQUE (operation_id)` en el registro de resultados. Una reserva activa puede consumirse o liberarse una sola vez. Un rechazo definitivo de consumo queda registrado para que repetir la operación devuelva el mismo resultado.
- **Pagos y la pasarela** usan `UNIQUE (operation_id)` para la clave idempotente. Pagos aplica también `UNIQUE (order_id, operation_type)` para registrar un cargo y un reembolso por pedido.
- **Envíos** usa `UNIQUE (order_id)` para registrar un solo envío aunque se vuelva a entregar `OrderConfirmed`.

## Seguridad

**Keycloak** provee OAuth 2.0 y OpenID Connect para el flujo integrado en local y staging. El cliente envía en `Authorization: Bearer` un token con la audiencia de LastUnit. Pedidos y Envíos validan en Laravel su firma, emisor, audiencia y vigencia, y usan su `sub` como identificador común del cliente. Las pruebas aisladas de Pedidos pueden usar tokens de **Sanctum**.

Las **Policies** limitan el acceso a los pedidos y envíos de cada cliente. Los operadores autorizados pueden reconciliar operaciones y reenviar mensajes. PostgreSQL, RabbitMQ y las consultas HTTP internas usan credenciales por servicio. En las bases del proyecto se revoca `CONNECT` a `PUBLIC` y se concede al rol del servicio correspondiente.

## Desarrollo y operación

| Área | Herramientas |
| --- | --- |
| Desarrollo local | Laravel Sail y Docker Compose con Kong, una instancia de PostgreSQL con cinco bases para las aplicaciones Laravel y un rol por aplicación. Telescope para inspeccionar consultas, peticiones y jobs. |
| Código y contratos | Composer, migraciones, Eloquent y SQL explícito para stock. Form Requests, API Resources y OpenAPI para HTTP. |
| Verificación | GitHub Actions ejecuta Pint y Pest. Las pruebas de integración usan PostgreSQL y RabbitMQ. k6 mide carga y latencia. |
| Observabilidad | OpenTelemetry PHP instrumenta la API y los workers. Grafana muestra las métricas de Prometheus y las trazas de Tempo. |
| Despliegue | Kubernetes para Kong, las aplicaciones y los workers. Minikube para desarrollo de infraestructura y Terraform para aprovisionar staging. |
| Redis | Contador compartido al desplegar varias réplicas de Kong. Uso opcional en Horizon para reportes y en Laravel Cache para el catálogo. |

## Criterios de aceptación

- Con una sola unidad disponible, se envían 50 solicitudes concurrentes con claves de idempotencia distintas. Se configuran los límites de Kong y Pedidos para admitirlas y se comprueba que las 50 devuelvan `202`. Al terminar el procesamiento, hay un pedido confirmado, 49 rechazados por falta de stock y un único cargo efectivo en la pasarela simulada.
- Si falta stock de uno de los SKU, el pedido se rechaza y el stock de los otros SKU conserva su valor.
- Dos solicitudes simultáneas del mismo cliente con la misma clave y los mismos ítems reciben el mismo ID y crean un solo pedido. Una repetición con los mismos ítems en otro orden devuelve el mismo ID aunque un SKU se haya desactivado. Cambiar una cantidad con la misma clave devuelve `409`.
- Volver a entregar un comando ya aplicado produce un solo efecto de negocio.
- Si RabbitMQ cae antes de publicar el primer comando de un pedido aceptado, el outbox lo conserva. Con stock y pago disponibles, el pedido llega a `CONFIRMED` con un solo cargo cuando se restablece RabbitMQ, incluso si durante la caída mostró `UNDER_REVIEW` y la consulta interna devolvió `404`.
- Si RabbitMQ devuelve un mensaje por falta de destino, el relé lo conserva pendiente en el outbox aunque reciba una confirmación de publicación.
- Si el worker de Pagos se reinicia antes de llamar a la pasarela o se pierde la respuesta después de cobrar, el pedido se recupera con un único cargo efectivo.
- Si el consumo de stock se rechaza después del cargo, el pedido queda rechazado tras confirmar un único reembolso y la liberación de la reserva.
- Si se rechaza definitivamente un reembolso o la liberación de una reserva, el pedido queda `UNDER_REVIEW`, el operador recibe un aviso y repetir la operación devuelve el rechazo sin aplicar otro efecto.
- Un resultado duplicado o tardío de un paso cerrado conserva el estado vigente del pedido.
- `GET /api/v1/health` devuelve `200` con PostgreSQL disponible aunque RabbitMQ esté caído, y `503` si falla la consulta a PostgreSQL.
- Procesar `OrderConfirmed` y sus reentregas registra un único envío. El dueño puede consultar su estado mediante Kong.
- Tres consultas a Pedidos y dos a Envíos en el mismo minuto, con la misma API key y un token válido, agotan la cuota de la prueba. La sexta consulta dentro de ese minuto devuelve `429`. Una segunda integración con su propia API key y otro `Consumer` en Kong tiene una cuota independiente.
