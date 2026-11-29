# LastUnit

API de pedidos, inventario, pagos simulados y seguimiento de envíos. El entorno local levanta el servicio de **Pedidos** con Laravel 13, PHP 8.5 y PostgreSQL 17. [Arquitectura de LastUnit](ARCHITECTURE.md)

## Requisitos

- Docker.
- PHP 8.5 y Composer para instalar las dependencias de Pedidos y preparar Laravel Sail.

## Desarrollo

### Preparar el entorno

Desde la raíz del repositorio, creá el `.env` de Docker Compose e instalá las dependencias de Pedidos.

```bash
test -f .env || cp .env.example .env

cd services/orders
composer install

if [ ! -f .env ]; then
  cp .env.example .env
  php artisan key:generate
fi

cd ../..
```

Laravel Sail aporta el `Dockerfile` para construir la imagen de PHP de Pedidos. Composer lo instala en `services/orders/vendor/`.

### Iniciar los servicios

Desde la raíz, construí y levantá Pedidos y PostgreSQL.

```bash
docker compose up -d --build --wait
docker compose ps
```

La primera vez que PostgreSQL inicializa su volumen, crea la base `orders` y el rol con el que Pedidos se conecta. El primer arranque también construye la imagen de Sail.

## Uso de la API

### Documentación interactiva

Scramble genera la documentación de la API de Pedidos. Con el entorno local levantado y el puerto predeterminado, podés consultar los endpoints y la especificación OpenAPI. [Documentación interactiva](http://localhost:8000/docs/api) · [Especificación OpenAPI](http://localhost:8000/docs/api.json)

### Comprobar el estado de Pedidos

| Ruta | Qué comprueba | Respuesta |
| --- | --- | --- |
| `GET /up` | Laravel está en ejecución. | `200 OK`. |
| `GET /api/v1/health` | Pedidos puede ejecutar `SELECT 1` en PostgreSQL. | `200 OK` con `{"status":"ok"}` o `503 Service Unavailable` con `{"status":"unavailable"}`. |

Con el puerto predeterminado, consultá las sondas en `http://localhost:8000` desde el navegador o con `curl`.

```bash
curl -i http://localhost:8000/up
curl -i http://localhost:8000/api/v1/health
```

### Probar la recuperación de PostgreSQL

Al detener PostgreSQL, la sonda devuelve `503`. Al volver a iniciar la base y repetir la consulta, devuelve `200`.

```bash
docker compose stop postgres
curl -i http://localhost:8000/api/v1/health

docker compose up -d --wait postgres
curl -i http://localhost:8000/api/v1/health
```

## Configuración

### Puertos y red

| Servicio | Puerto interno | Acceso local predeterminado | Variable del `.env` raíz |
| --- | ---: | --- | --- |
| Pedidos (`orders`) | `80` | `http://localhost:8000` | `ORDERS_PORT` |
| PostgreSQL (`postgres`) | `5432` | `localhost:5432` | `POSTGRES_PORT` |

Para cambiar un puerto local, editá la variable correspondiente en el `.env` de la raíz y ejecutá `docker compose up -d`. Compose ajusta `APP_URL` a `ORDERS_PORT`.

Desde un cliente PostgreSQL local, conectate a `localhost` con el puerto publicado, la base `orders`, el usuario `orders` y la contraseña `ORDERS_DB_PASSWORD` del `.env` de la raíz. Dentro de Docker, Pedidos sigue usando `postgres:5432`.

### Variables de entorno

La raíz contiene la [plantilla de Compose](.env.example). Pedidos tiene su propia [plantilla de Laravel](services/orders/.env.example).

| Entorno | Variables | Uso |
| --- | --- | --- |
| Compose | `POSTGRES_ADMIN_PASSWORD`, `ORDERS_DB_PASSWORD` | Contraseñas de desarrollo. Configuralas antes de inicializar el volumen. |
| Compose | `WWWUSER`, `WWWGROUP`, `SAIL_XDEBUG_MODE` | Usuario y grupo de Sail y modo de depuración de PHP. |
| Pedidos | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` | Configuración de Laravel. |
| Pedidos | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Conexión a PostgreSQL. Compose pasa estos valores al contenedor. |
| Pedidos | `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION` | Caché en archivos, sesiones en memoria y colas síncronas en el entorno local. |

## Comandos de desarrollo

Ejecutá estos comandos desde la raíz del repositorio.

### Cargar productos de ejemplo

```bash
docker compose exec -T orders php artisan migrate --seed
```

### Consultar logs

```bash
docker compose logs -f orders
```

### Verificar PostgreSQL

```bash
docker compose exec -T orders php artisan db:show --database=pgsql --no-interaction
```

### Ejecutar pruebas y comprobar el formato

```bash
docker compose exec -T orders php artisan test
docker compose exec -T orders php vendor/bin/pint --test
```

Las pruebas de Pest cubren el arranque de Laravel y las respuestas `200` y `503` de la sonda de salud con una consulta a PostgreSQL simulada.

### Integración continua

GitHub Actions prueba todos los servicios de la matriz en cada PR hacia `main`, cada push a `main` y cada ejecución manual. El check `CI` reúne los resultados.

Cada job valida Docker Compose, valida y audita las dependencias de Composer, construye la imagen y ejecuta Pint y Pest.

Para incorporar un servicio Laravel, usá el mismo nombre para su carpeta en `services/` y su servicio en Docker Compose. Agregá ese nombre a la matriz de `ci.yml`. [Workflow de CI](.github/workflows/ci.yml)

### Detener el entorno

```bash
docker compose down
```

El volumen `postgres-data` conserva los datos de desarrollo entre arranques.
