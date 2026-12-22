# php-api

REST API for the Next.js frontend, built with [Laravel 12](https://laravel.com/docs/12.x) (PHP 8.4) and PostgreSQL. Authentication uses [Laravel Sanctum](https://laravel.com/docs/12.x/sanctum) API tokens.

## Requirements

[Docker Desktop](https://www.docker.com/products/docker-desktop/) is always required: it runs PostgreSQL. The API itself can run in two ways:

| Variant             | Also needs on the host | API URL |
| ------------------- | ---------------------- | ------- |
| **A. Sail**         | Nothing                | `http://localhost:8080` (`APP_PORT`) |
| **B. Local PHP**    | PHP 8.4+ with `pdo_pgsql` and `gd` (`php -m \| grep -E "pdo_pgsql\|gd"`), [Composer](https://getcomposer.org) and [Laravel Valet](https://laravel.com/docs/12.x/valet) | `http://php-api.test` |

Use Sail if PHP 8.4 cannot be installed on the host.

The rest of this README writes commands for local PHP. With Sail, replace the prefix:

| Local PHP         | Sail                             |
| ----------------- | -------------------------------- |
| `php artisan ...` | `./vendor/bin/sail artisan ...`  |
| `composer ...`    | `./vendor/bin/sail composer ...` |
| `vendor/bin/pint` | `./vendor/bin/sail pint`         |

Typing only `sail` gives `command not found` unless you define an alias. For zsh:

```bash
echo "alias sail='./vendor/bin/sail'" >> ~/.zshrc
source ~/.zshrc
```

The alias works from the project root.

## Installation

### 1. Install dependencies

**A. Sail.** On a fresh clone `vendor/bin/sail` does not exist yet, so the first install runs in a temporary container. It only needs Docker, not PHP or Composer on the host:

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install
```

After that, use Sail (see [Composer with Sail](#composer-with-sail)).

**B. Local PHP:**

```bash
composer install
```

### 2. Configure the environment

```bash
cp .env.example .env
```

In `.env`, set `DB_PASSWORD` (required by the database container) and the values of your variant:

| Variable  | A. Sail                 | B. Local PHP          |
| --------- | ----------------------- | --------------------- |
| `APP_URL` | `http://localhost:8080` | `http://php-api.test` |
| `DB_HOST` | `pgsql`                 | `127.0.0.1`           |
| `DB_PORT` | `5432`                  | `5433`                |

### 3. Start the containers

The PostgreSQL instance is defined in [compose.yaml](compose.yaml) and reads `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` from `.env`. The Sail container reaches it at `pgsql:5432` (`DB_HOST` and `DB_PORT`). It is published on the host at `127.0.0.1:5433` (`FORWARD_DB_PORT`) so it does not conflict with a local PostgreSQL on port 5432.

```bash
# A. Sail: API and database
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate

# B. Local PHP: database only
docker compose up -d pgsql
docker compose ps   # wait until the pgsql service is "healthy"
php artisan key:generate
```

The database, the user and the `php_api_testing` database used by the tests are created on the first start only. If you change those values later, recreate the volume.

Useful commands:

```bash
docker compose stop                                   # stop the containers, keep the data
docker compose exec pgsql psql -U php_api -d php_api  # open a psql shell
docker compose down -v                                # remove the containers AND the data volume
```

### 4. Run the migrations and seeders

```bash
# A. Sail
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan db:seed

# B. Local PHP
php artisan migrate
php artisan db:seed
```

To start over, `migrate:fresh --seed` **deletes all the data** and runs both steps again.

The seeders load catalogs, demo CRM data and an admin user (login `admin`, password `admin`).

### 5. Link the public storage

Attachments and profile images are stored on the `public` disk:

```bash
./vendor/bin/sail artisan storage:link   # A. Sail
php artisan storage:link                 # B. Local PHP
```

The link holds an absolute path, so when you switch variants delete `public/storage` and create it again.

## Composer with Sail

Run Composer inside the Sail container, which has the PHP version the project requires. With an older PHP on the host, `composer install` fails with `your php version does not satisfy that requirement`; do not work around it with `--ignore-platform-reqs`.

```bash
./vendor/bin/sail up -d                             # the containers must be running

./vendor/bin/sail composer install                  # install the versions in composer.lock (after a git pull)
./vendor/bin/sail composer outdated --direct        # list available updates
./vendor/bin/sail composer update vendor/package -W # update one package and its dependencies
./vendor/bin/sail composer update                   # update everything allowed by composer.json
./vendor/bin/sail composer require vendor/package   # add a package
./vendor/bin/sail composer audit                    # check for known vulnerabilities
```

After an update, run `./vendor/bin/sail artisan test` and commit `composer.json` and `composer.lock` together.

To update Composer itself, rebuild the Sail image:

```bash
./vendor/bin/sail build --no-cache
./vendor/bin/sail up -d
```

To create alias Example: `sail composer install`

```bash
echo "alias sail='./vendor/bin/sail'" >> ~/.zshrc
source ~/.zshrc
sail composer install
```

## Serving with Valet

Only for the local PHP variant. From the project root:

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
