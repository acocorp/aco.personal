set dotenv-load

# Iniciar ambiente
up:
    docker compose up -d

# Parar ambiente
down:
    docker compose down

# Entrar no container app
shell:
    docker compose exec app sh

# Rodar artisan
artisan *args:
    docker compose exec app php artisan {{args}}

# Rodar composer
composer *args:
    docker compose exec app composer {{args}}

# Instalar deps PHP e Node
install:
    docker compose exec app composer install
    docker compose exec app npm install

# Build assets
build:
    docker compose exec app npm run build

# Vite dev server
dev:
    docker compose exec app npm run dev

# Rodar migrations
migrate:
    docker compose exec app php artisan migrate

# Recriar banco com seed
fresh:
    docker compose exec app php artisan migrate:fresh --seed

# Rodar testes
test *args:
    docker compose exec app php artisan test {{args}}

# Code style
pint:
    docker compose exec app ./vendor/bin/pint

# Static analysis
stan:
    docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=1G

# Gerar componente Livewire
livewire name:
    docker compose exec app php artisan make:livewire {{name}}

# Gerar model com migration, factory, seeder, policy
model name:
    docker compose exec app php artisan make:model {{name}} -mfsp

# Limpar caches
clear:
    docker compose exec app php artisan optimize:clear

# Logs em tempo real
logs:
    docker compose logs -f app queue

# Restaurar o dump de exercícios na kronos_gym_api (roda no host, contra o Postgres do compose)
gym-api-restore:
    cd ${KRONOS_GYM_API_PATH:-../api-easygym} && npm install && \
    DATABASE_URL=postgres://${KRONOS_GYM_API_DB_USER:-kronos_gym_api}:${KRONOS_GYM_API_DB_PASSWORD:-kronos_gym_api}@127.0.0.1:${DB_FORWARD_PORT:-5440}/${KRONOS_GYM_API_DB_NAME:-kronos_gym_api} \
    npm run db:restore
