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

## Outbound email (SMTP)

`.env.example` ships with `MAIL_MAILER=log`: messages are written to the log, not delivered. To send real mail, set SMTP in `.env` and keep `MAIL_FROM_ADDRESS` as an address the provider accepts (SPF/DKIM). From stays that system address; the seller's name and Reply-To come from the authenticated user.

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_SCHEME=smtp
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS="no-reply@example.com"
MAIL_FROM_NAME="${APP_NAME}"
```

Gmail: enable 2-Step Verification, create an [App password](https://myaccount.google.com/apppasswords), then `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_SCHEME=smtp` (STARTTLS is negotiated on 587; `tls` is not a valid scheme and every send fails), and the same Gmail address in `MAIL_USERNAME` and `MAIL_FROM_ADDRESS`. If Google says that option is not available for the account, SMTP with a password will not work; use another provider.

After changing mail settings, run `php artisan config:clear`. Sending also needs a queue worker (see below).

## Queue

`.env` uses `QUEUE_CONNECTION=database`. Outbound email and RAG indexing run as jobs. Without a worker they stay pending.

**Develop** (leave this running in a terminal):

```bash
php artisan queue:work
```

**Production:** do not start `queue:work` over SSH and leave the session. Run it as a supervised process that restarts on failure and on deploy, for example [Supervisor](https://laravel.com/docs/12.x/queues#supervisor-configuration):

```ini
[program:php-api-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/php-api/artisan queue:work database --sleep=1 --tries=1 --timeout=120
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/path/to/php-api/storage/logs/worker.log
```

After a deploy: `php artisan config:cache` and `php artisan queue:restart` so workers pick up the new code.

## AI assistant

Set `LLM_DRIVER` and the matching API key (`ANTHROPIC_API_KEY`, `OPENAI_API_KEY` or `GEMINI_API_KEY`). Assistant search also needs embeddings (`EMBEDDING_API_KEY` or it falls back to `GEMINI_API_KEY`).

Index existing notes, events and PDF attachments once (and again after a large seed or when changing the embeddings model, with `--fresh`):

```bash
php artisan rag:index
```

Then keep the queue worker running so new notes are indexed (`RAG_AUTO_INDEX=true`) and so the assistant and email jobs run.

## Optional services

| Variable            | Used for                                      |
| ------------------- | --------------------------------------------- |
| `ANTHROPIC_API_KEY` | LLM (default `LLM_DRIVER=anthropic`)          |
| `GEMINI_API_KEY`    | LLM (`LLM_DRIVER=gemini`) and RAG embeddings  |
| `OPENAI_API_KEY`    | LLM (`LLM_DRIVER=openai`)                     |
| `BANXICO_TOKEN`     | Exchange rates from the Banxico API           |

## Tests and code style

```bash
php artisan test     # runs on the php_api_testing database, the pgsql container must be running
vendor/bin/pint
```
