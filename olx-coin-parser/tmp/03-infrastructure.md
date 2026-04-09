# Інфраструктура (Docker)

## Контейнери

```
┌─────────────────────────────────────────────────────────────┐
│                    docker-compose.yml                         │
│                                                              │
│  ┌─────────────┐    Образ: php:8.3-cli + extensions          │
│  │  olx-coin   │    Команда: php artisan serve :8000         │
│  │    -app     │    Роль: основний PHP-сервер                │
│  │   :8000     │    Залежності: mysql, redis                 │
│  └─────────────┘                                             │
│                                                              │
│  ┌─────────────┐    Образ: той самий php:8.3-cli             │
│  │  olx-coin   │    Команда: php artisan queue:work database │
│  │   -queue    │              --tries=2 --backoff=60,300     │
│  │             │    Роль: обробка AnalyzeCoinAdJob            │
│  └─────────────┘                                             │
│                                                              │
│  ┌─────────────┐    Образ: той самий php:8.3-cli             │
│  │  olx-coin   │    Команда: php artisan schedule:work       │
│  │ -scheduler  │    Роль: планувальник задач (щохвилини      │
│  │             │          перевіряє routes/console.php)       │
│  └─────────────┘                                             │
│                                                              │
│  ┌─────────────┐    Образ: mysql:8.0                         │
│  │  olx-coin   │    Порт: 33061 (host) → 3306 (container)   │
│  │   -mysql    │    Volume: mysql_data + schema.sql init     │
│  │             │    Роль: основна БД                         │
│  └─────────────┘                                             │
│                                                              │
│  ┌─────────────┐    Образ: redis:7-alpine                    │
│  │  olx-coin   │    Порт: 63791 (host) → 6379 (container)   │
│  │   -redis    │    Роль: кеш (Numista API responses)        │
│  └─────────────┘                                             │
│                                                              │
│  ┌─────────────┐    Образ: phpmyadmin/phpmyadmin             │
│  │  olx-coin   │    Порт: 38521 (host) → 80 (container)     │
│  │    -pma     │    Роль: веб-інтерфейс до MySQL             │
│  └─────────────┘                                             │
│                                                              │
│  Network: olx-net (bridge)                                   │
│  Volumes: mysql_data (persistent)                            │
└─────────────────────────────────────────────────────────────┘
```

## Dockerfile (docker/Dockerfile)

```dockerfile
FROM php:8.3-cli

# Extensions
RUN docker-php-ext-install pdo_mysql xml curl zip bcmath
RUN pecl install redis && docker-php-ext-enable redis

# Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# PHP config
RUN echo "memory_limit=512M" > /usr/local/etc/php/conf.d/memory.ini

WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --optimize-autoloader

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
```

## Команди керування

```bash
# Запуск всіх сервісів
docker compose up -d --build

# Зупинка
docker compose down

# Логи
docker logs olx-coin-app --tail=50
docker logs olx-coin-queue --tail=50
docker logs olx-coin-scheduler --tail=20

# Виконання команд в контейнері
docker exec -i olx-coin-app sh -c "{команда}"

# Доступ до MySQL
docker exec -it olx-coin-mysql mysql -uroot -proot olx_coin_parser

# PhpMyAdmin
http://localhost:38521
```

## ENV-змінні (не показуючи значення)

```
# Laravel
APP_KEY=                    # auto-generated
APP_ENV=local
APP_DEBUG=true

# MySQL
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=olx_coin_parser
DB_USERNAME=...
DB_PASSWORD=...

# Redis
REDIS_HOST=redis
REDIS_PORT=6379

# Queue
QUEUE_CONNECTION=database

# AI (один з трьох)
AI_PROVIDER=gemini          # gemini | claude | null
GEMINI_API_KEY=...
GEMINI_MODEL=gemini-1.5-flash
ANTHROPIC_API_KEY=...
ANTHROPIC_MODEL=claude-sonnet-4-6

# Зовнішні API
NUMISTA_API_KEY=...

# Telegram
TELEGRAM_BOT_TOKEN=...
TELEGRAM_CHAT_ID=...
```
