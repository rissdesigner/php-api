# php-api

REST API for the Next.js frontend, built with [Laravel 12](https://laravel.com/docs/12.x) (PHP 8.2) and PostgreSQL. Authentication uses [Laravel Sanctum](https://laravel.com/docs/12.x/sanctum) API tokens.

## Requirements

- PHP 8.2+ with the `pdo_pgsql` extension (`php -m | grep pdo_pgsql`)
- [Composer](https://getcomposer.org)
- [Laravel Valet](https://laravel.com/docs/12.x/valet)
- [Docker Desktop](https://www.docker.com/products/docker-desktop/)

## Installation

### 1. Install dependencies

```bash
composer install
```

### 2. Configure the environment

```bash
cp .env.example .env
php artisan key:generate
```

In `.env`, set `DB_PASSWORD` (required by the database container) and check that `APP_URL` matches the Valet URL.

### 3. Start the database (Docker)

The PostgreSQL instance is defined in [compose.yaml](compose.yaml) and reads `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` from `.env`. It listens on `127.0.0.1:5433` so it does not conflict with a local PostgreSQL on port 5432.

```bash
docker compose up -d
docker compose ps   # wait until the pgsql service is "healthy"
```

The database, the user and the `php_api_testing` database used by the tests are created on the first start only. If you change those values later, recreate the volume.

Useful commands:

```bash
docker compose stop                                   # stop the container, keep the data
docker compose exec pgsql psql -U php_api -d php_api  # open a psql shell
docker compose down -v                                # remove the container AND its data volume
```

### 4. Run the migrations and seeders

```bash
php artisan migrate
php artisan db:seed

php artisan migrate:fresh --seed
```

The seeders load catalogs, demo CRM data and an admin user (login `admin`, password `admin`).

### 5. Link the public storage

Attachments and profile images are stored on the `public` disk:

```bash
php artisan storage:link
```

## Serving with Valet

From the project root:

```bash
valet link php-api
valet links          # confirm the site is registered
```

The API is now available at `http://php-api.test`. If the parent directory is already parked with `valet park`, the link is not needed.

For HTTPS, run `valet secure php-api` and change `APP_URL` to `https://php-api.test`.

## Optional services

| Variable            | Used for                              |
| ------------------- | ------------------------------------- |
| `ANTHROPIC_API_KEY` | AI-generated contact summaries        |
| `BANXICO_TOKEN`     | Exchange rates from the Banxico API   |

## Tests and code style

```bash
php artisan test     # runs on the php_api_testing database, the pgsql container must be running
vendor/bin/pint
```
