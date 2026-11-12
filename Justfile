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

# Restaurar o dump de exercícios na aco_api (roda no host, contra o Postgres do compose)
gym-api-restore:
    cd ${ACO_API_PATH:-../aco.api} && npm install && \
    DATABASE_URL=postgres://${ACO_API_DB_USER:-aco_api}:${ACO_API_DB_PASSWORD:-aco_api}@127.0.0.1:${DB_FORWARD_PORT:-5440}/${ACO_API_DB_NAME:-aco_api} \
    npm run db:restore
