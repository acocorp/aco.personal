set dotenv-load

up:
    docker compose up -d

down:
    docker compose down

shell:
    docker compose exec app sh

logs:
    docker compose logs -f app queue

artisan *args:
    docker compose exec app php artisan {{args}}

fresh:
    docker compose exec app php artisan migrate:fresh --seed

composer *args:
    docker compose exec app composer {{args}}

install:
    docker compose exec app composer install
    docker compose exec app npm ci

dev:
    docker compose exec app npm run dev

check:
    docker compose exec app composer check

test:
    docker compose exec app composer test

build:
    docker compose exec app npm run build

gym-api-restore:
    cd ${ACO_API_PATH:-../aco.api} && npm install && \
    DATABASE_URL=postgres://${ACO_API_DB_USER:-aco_api}:${ACO_API_DB_PASSWORD:-aco_api}@127.0.0.1:${DB_FORWARD_PORT:-5440}/${ACO_API_DB_NAME:-aco_api} \
    npm run db:restore
