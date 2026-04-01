# CLAUDE.md

Цей файл містить інструкції для Claude Code (claude.ai/code) при роботі з репозиторієм.

## Проєкт

**OLX Coin Parser** — Laravel 13 застосунок, що збирає оголошення про монети з OLX.ua, фільтрує їх правилами, аналізує перспективні за допомогою AI (Claude або Gemini), порівнює ціни через Numista API і надсилає Telegram-алерти про недооцінені монети.

**Стек:** PHP 8.3, Laravel 13, MySQL 8.0, Redis, Docker Compose
**Код:** `olx-coin-parser/`

## Ключові правила

- **Всі команди виконуються в Docker**: `docker exec -i olx-coin-app sh -c "{команда}"`
- **Міграції Laravel заборонені** — схема живе в `database/schema.sql`, MySQL застосовує її автоматично при першому старті
- **Ніколи не читати `.env` файли** — містять реальні облікові дані
- **Тести використовують SQLite :memory:** — безпечно запускати будь-коли
- **Ніколи не використовувати `php artisan test`** — використовувати `vendor/bin/phpunit -c phpunit.xml`

## Docker-команди

```bash
# Запустити всі сервіси (app + queue + scheduler + mysql + redis)
docker compose up -d --build

# Встановити/оновити залежності
docker exec -i olx-coin-app sh -c "composer install"

# Artisan-команди
docker exec -i olx-coin-app sh -c "php artisan olx:parse --query=монеты --limit=10"
docker exec -i olx-coin-app sh -c "php artisan olx:analyze --limit=20"
docker exec -i olx-coin-app sh -c "php artisan olx:setup-telegram"

# Логи
docker logs olx-coin-queue --tail=50
docker logs olx-coin-scheduler --tail=20

# Якість коду
docker exec -i olx-coin-app sh -c "vendor/bin/pint"
docker exec -i olx-coin-app sh -c "vendor/bin/phpunit -c phpunit.xml"
```

## Artisan-команди

| Команда | Призначення |
|---------|-------------|
| `olx:parse --query=монеты --limit=50 --analyze` | Скрейп OLX + відправка завдань на аналіз |
| `olx:analyze --limit=20` | Відправка завдань для ще не проаналізованих оголошень |
| `olx:setup-telegram` | Інтерактивний майстер налаштування Telegram-бота |

## Архітектура

### Потік даних
```
Скрейп OLX → OlxAdSaver (БД) → CoinBaseScorer (score < 40 = пропустити)
→ AI Analyzer (Claude/Gemini/Null) → PriceComparisonEngine (Numista melt value)
→ вердикт (GOLD/GOOD/OK/PASS/SKIP) → TelegramNotifier (якщо GOLD/GOOD)
```

### Контракти (7 інтерфейсів у `app/Contracts/`)
`AdParserInterface`, `AdDetailsFetcherInterface`, `PriceFetcherInterface`,
`CoinAnalyzerInterface`, `CoinScorerInterface`, `AlertNotifierInterface`, `ExchangeRateInterface`

### Карта сервісів

| Шлях | Клас | Реалізує |
|------|------|----------|
| `Services/Parsers/OlxSearchFetcher` | HTTP-запити до пошуку OLX (user-agent ротація) | — |
| `Services/Parsers/OlxHtmlParser` | DOM Crawler: HTML → масив | — |
| `Services/Parsers/OlxDetailsFetcher` | Завантаження і парсинг сторінки оголошення | `AdDetailsFetcherInterface` |
| `Services/Parsers/OlxAdSaver` | `updateOrCreate` в БД | — |
| `Services/Analyzers/CoinBaseScorer` | Правиловий пре-фільтр (score 0-100) | `CoinScorerInterface` |
| `Services/Analyzers/ClaudeAiAnalyzer` | Аналіз через Claude API | `CoinAnalyzerInterface` |
| `Services/Analyzers/GeminiAiAnalyzer` | Аналіз через Google Gemini API | `CoinAnalyzerInterface` |
| `Services/Analyzers/NullCoinAnalyzer` | Заглушка коли AI вимкнено | `CoinAnalyzerInterface` |
| `Services/PriceComparison/NumistaFetcher` | Numista API + melt value розрахунок | `PriceFetcherInterface` |
| `Services/PriceComparison/PriceComparisonEngine` | Оркестрація фетчерів + розрахунок маржі | — |
| `Services/Exchange/FixedExchangeRate` | Конвертація USD/EUR/UAH (статичні курси) | `ExchangeRateInterface` |
| `Services/Notifications/TelegramNotifier` | Надсилання Telegram-алертів | `AlertNotifierInterface` |
| `Jobs/AnalyzeCoinAdJob` | Завдання черги: score → AI → ціни → сповіщення | — |
| `Enums/Verdict` | Enum вердиктів: GOLD/GOOD/OK/PASS/SKIP/UNKNOWN/ERROR | — |

### DI-біндинги (`app/Providers/AppServiceProvider.php`)
Всі інтерфейси прив'язуються тут. AI-провайдер вибирається через `AI_PROVIDER` в `.env`.

## База даних

Таблиці: `olx_ads`, `coin_analyses`, `price_sources`, `telegram_alerts`, `jobs`, `failed_jobs`, `cache`, `cache_locks`

Схема: `database/schema.sql` — сирий SQL, MySQL застосовує автоматично при ініціалізації.
**Зміна схеми:** редагувати `schema.sql` + надати сирий `ALTER TABLE` SQL.

## ENV-змінні

```
# AI провайдер: gemini | claude | null
AI_PROVIDER=gemini

# Google Gemini (безкоштовно — aistudio.google.com)
GEMINI_API_KEY=AIza...
GEMINI_MODEL=gemini-1.5-flash   # або gemini-1.5-pro

# Anthropic Claude (платний — console.anthropic.com, підписка claude.ai НЕ підходить)
ANTHROPIC_API_KEY=sk-ant-...

# Numista (безкоштовно — numista.com/api)
NUMISTA_API_KEY=...

# Telegram
TELEGRAM_BOT_TOKEN=          # від @BotFather
TELEGRAM_CHAT_ID=            # ваш chat id
```

### Ціноутворення (Numista melt value)
eBay і Catawiki видалені — не працювали. Поточна логіка:
- Срібло: `вага × чистота × $1.00/г × 2.5`
- Золото: `вага × чистота × $97.00/г × 1.5`
- Платина: `вага × чистота × $32.00/г × 1.5`

## Команди пайплайну

| Команда | Призначення |
|---------|-------------|
| `/coin-feature "опис"` | Повний пайплайн фічі (кроки 0-7, 2 гейти) |
| `/coin-bug "опис"` | Пайплайн виправлення багу |
| `/coin-improvement "опис"` | Рефакторинг (включає code-simplifier) |
| `/coin-quick-fix "опис"` | Тривіальне виправлення (без planner, без ретраїв) |
| `/coin-review` | Lint + code review + security паралельно |
| `/coin-test` | Запуск тестів |
| `/coin-security` | Grep-сканування безпеки |

Повний опис проєкту і бізнес-логіка: `olx-coin-parser/PROJECT.md`
