# Структура файлів проєкту

```
olx-coin-parser/
│
├── app/
│   ├── Console/Commands/
│   │   ├── ParseOlxCoinsCommand.php      ← olx:parse (скрейпінг + збереження)
│   │   ├── AnalyzeCoinsCommand.php       ← olx:analyze (запуск аналізу)
│   │   └── SetupTelegramCommand.php      ← olx:setup-telegram (налаштування бота)
│   │
│   ├── Contracts/
│   │   ├── AdDetailsFetcherInterface.php ← fetch(url): ?array
│   │   ├── AdParserInterface.php         ← parse(query, limit): int
│   │   ├── AlertNotifierInterface.php    ← notify(ad, analysis): void
│   │   ├── CoinAnalyzerInterface.php     ← analyze(ad): array
│   │   ├── CoinScorerInterface.php       ← score(ad): int, scoreDetailed(ad): array
│   │   ├── ExchangeRateInterface.php     ← convert(), getRate()
│   │   └── PriceFetcherInterface.php     ← search(query): array, platform(): string
│   │
│   ├── Enums/
│   │   └── Verdict.php                   ← GOLD|GOOD|OK|PASS|SKIP|UNKNOWN|ERROR
│   │
│   ├── Http/Controllers/
│   │   └── Controller.php                ← базовий (порожній)
│   │
│   ├── Jobs/
│   │   └── AnalyzeCoinAdJob.php          ← async: score → AI → price → verdict → telegram
│   │
│   ├── Models/
│   │   ├── OlxAd.php                    ← оголошення з OLX
│   │   ├── CoinAnalysis.php             ← результат аналізу
│   │   ├── SellerProfile.php            ← профіль продавця
│   │   ├── PriceSource.php              ← ціна з зовнішнього ринку
│   │   └── User.php                     ← стандартний Laravel user
│   │
│   ├── Providers/
│   │   └── AppServiceProvider.php        ← DI bindings (інтерфейси → реалізації)
│   │
│   └── Services/
│       ├── Analyzers/
│       │   ├── CoinBaseScorer.php        ← евристичний scoring (0-100)
│       │   ├── ClaudeAiAnalyzer.php      ← Anthropic Claude API
│       │   ├── GeminiAiAnalyzer.php      ← Google Gemini API
│       │   └── NullCoinAnalyzer.php      ← заглушка (AI off)
│       │
│       ├── Exchange/
│       │   └── FixedExchangeRate.php     ← статичні курси USD/EUR/UAH
│       │
│       ├── Notifications/
│       │   └── TelegramNotifier.php      ← Telegram Bot API
│       │
│       ├── Parsers/
│       │   ├── OlxSearchFetcher.php      ← HTTP до OLX (пошук + категорія)
│       │   ├── OlxHtmlParser.php         ← HTML → масив (DomCrawler)
│       │   ├── OlxDetailsFetcher.php     ← fetch + parse деталей оголошення
│       │   ├── OlxAdSaver.php            ← фільтрація + збереження в БД
│       │   ├── NumismaticFilter.php      ← чи є нумізматикою (keywords)
│       │   └── SellerProfileUpdater.php  ← оновлення профілю продавця
│       │
│       └── PriceComparison/
│           ├── PriceComparisonEngine.php ← оркестрація цін + verdict
│           └── NumistaFetcher.php        ← Numista API (melt value)
│
├── config/
│   ├── app.php                           ← Laravel core
│   ├── auth.php                          ← аутентифікація
│   ├── cache.php                         ← Redis cache
│   ├── database.php                      ← MySQL connection
│   ├── filesystems.php                   ← файлове сховище
│   ├── logging.php                       ← логування
│   ├── mail.php                          ← email (не використовується)
│   ├── queue.php                         ← database queue driver
│   ├── services.php                      ← AI, Telegram, Numista ключі
│   └── session.php                       ← сесії (не використовується)
│
├── database/
│   ├── schema.sql                        ← повна схема MySQL (8 таблиць)
│   └── factories/
│       ├── UserFactory.php
│       ├── OlxAdFactory.php              ← 15+ states для тестів
│       ├── CoinAnalysisFactory.php
│       └── SellerProfileFactory.php
│
├── routes/
│   ├── web.php                           ← GET / → welcome
│   └── console.php                       ← scheduler: парсинг + очищення
│
├── tests/
│   ├── TestCase.php
│   ├── Unit/
│   │   ├── ExampleTest.php
│   │   └── CoinBaseScorerTest.php        ← 62 тести
│   ├── Feature/
│   │   ├── ExampleTest.php
│   │   └── SystemDiagnosticTest.php      ← 20 тестів
│   └── Integration/
│       ├── ClaudeAnalyzerIntegrationTest.php
│       └── GeminiAnalyzerIntegrationTest.php
│
├── docker/
│   └── Dockerfile                        ← PHP 8.3-cli + extensions
│
├── docker-compose.yml                    ← 6 сервісів
├── composer.json                         ← Laravel 13 + залежності
├── phpunit.xml                           ← тест-конфіг (SQLite :memory:)
├── PROJECT.md                            ← бізнес-документація
├── CLAUDE.md                             ← інструкції для AI-ассистента
└── .env                                  ← секрети (НІКОЛИ не читати)
```
