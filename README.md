# LastUnit

API de pedidos, inventario, pagos simulados y seguimiento de envíos. [Diseño del proyecto](ARCHITECTURE.md)

## Servicio de Pedidos

Pedidos está en `services/orders/` y usa Laravel 13 con PHP 8.5. Docker Compose construye el contenedor `orders` con Laravel Sail.

## Arranque local

Con Docker Desktop iniciado en modo de contenedores Linux, instalá las dependencias de Pedidos. En Windows podés hacerlo desde Git Bash.

```bash
cd services/orders
composer.bat install
```

Si todavía no existe `services/orders/.env`, copiá `.env.example` a `.env` y ejecutá `php.exe artisan key:generate` desde `services/orders/`.

Volvé a la raíz del repositorio para preparar la configuración de Compose y levantar Pedidos con PostgreSQL.

```bash
test -f .env || cp .env.example .env
docker compose up -d --build --wait
```

## Verificar PostgreSQL

Pedidos se conecta al servicio `postgres` con la base y el rol `orders`. Para verificar la conexión, ejecutá este comando desde la raíz.

```bash
docker compose exec -T orders php artisan db:show --database=pgsql --no-interaction
```

PostgreSQL crea la base `orders` y el rol `orders` al inicializar el volumen. Podés ajustar `ORDERS_DB_PASSWORD` y `POSTGRES_ADMIN_PASSWORD` en el `.env` de la raíz antes del primer arranque.
