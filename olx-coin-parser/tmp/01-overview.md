# OLX Coin Parser — Огляд проєкту

## Що це

Автоматизована система для пошуку недооцінених монет на OLX.ua. Скрейпить оголошення, фільтрує нумізматику, оцінює евристично, аналізує AI, порівнює ціни з міжнародним ринком, надсилає Telegram-алерти про вигідні знахідки.

## Стек

| Компонент | Технологія |
|-----------|-----------|
| Backend | PHP 8.3, Laravel 13 |
| БД | MySQL 8.0 |
| Кеш | Redis 7 |
| Черга | Laravel Queue (database driver) |
| AI | Google Gemini / Anthropic Claude |
| Ціни | Numista API (melt value) |
| Сповіщення | Telegram Bot API |
| Парсинг | Symfony DomCrawler, Guzzle HTTP |
| Оточення | Docker Compose (6 контейнерів) |
| Тести | PHPUnit 12, SQLite :memory: |
| Лінтер | Laravel Pint (PSR-12) |

## Ключові метрики

- **5 модулів** (Analyzers, Parsers, PriceComparison, Exchange, Notifications)
- **7 контрактів** (інтерфейси для DI)
- **5 моделей** (OlxAd, CoinAnalysis, SellerProfile, PriceSource, User)
- **3 artisan-команди** (parse, analyze, setup-telegram)
- **1 Job** (AnalyzeCoinAdJob — асинхронний аналіз)
- **84 тести** (Unit + Feature + Integration)

## Вердикти аналізу

```
GOLD   — маржа 400%+, ризик <40%  → Telegram-алерт
GOOD   — маржа 200%+, ризик <60%  → Telegram-алерт
OK     — маржа 100%+              → зберігається, без алерту
PASS   — маржа <100%              → не цікаво
SKIP   — маржа <50% або ризик >70%
UNKNOWN — не знайдено ціни для порівняння
ERROR  — помилка під час аналізу
```
