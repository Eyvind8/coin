# Контракти (Interfaces) та Моделі

## Контракти (app/Contracts/)

### Діаграма залежностей

```
┌───────────────────────┐
│  CoinScorerInterface  │◄─── CoinBaseScorer
│  score(OlxAd): int    │
│  scoreDetailed(): arr  │
└───────────────────────┘

┌───────────────────────┐
│ CoinAnalyzerInterface │◄─── ClaudeAiAnalyzer
│  analyze(OlxAd): arr  │◄─── GeminiAiAnalyzer
│                       │◄─── NullCoinAnalyzer
└───────────────────────┘

┌───────────────────────┐
│ PriceFetcherInterface │◄─── NumistaFetcher
│  search(query): arr   │
│  platform(): string   │
└───────────────────────┘

┌───────────────────────┐
│AlertNotifierInterface │◄─── TelegramNotifier
│  notify(ad, analysis) │
└───────────────────────┘

┌───────────────────────┐
│ExchangeRateInterface  │◄─── FixedExchangeRate
│  convert(amt,from,to) │
│  getRate(from, to)    │
└───────────────────────┘

┌───────────────────────┐
│AdDetailsFetcherIface  │◄─── OlxDetailsFetcher
│  fetch(url): ?array   │
└───────────────────────┘

┌───────────────────────┐
│  AdParserInterface    │     (не реалізовано в коді)
│  parse(query,limit)   │
└───────────────────────┘
```

---

## Моделі (app/Models/)

### Діаграма зв'язків

```
                 SellerProfile
                 ┌──────────────┐
                 │ seller_id PK │
                 │ is_dealer    │
                 │ avg_base_score│
                 │ gold_count   │
                 └──────┬───────┘
                        │ 1:N (seller_id)
                        ▼
    ┌───────────────────────────────────┐
    │              OlxAd                │
    │ ┌─────────────────────────────┐   │
    │ │ id, olx_id, title, price    │   │
    │ │ description, url            │   │
    │ │ photos_count, category      │   │
    │ │ seller_id → SellerProfile   │   │
    │ │ status, published_at        │   │
    │ └─────────────────────────────┘   │
    └───────────────┬───────────────────┘
                    │ 1:N (olx_ad_id)
                    ▼
    ┌───────────────────────────────────┐
    │          CoinAnalysis             │
    │ ┌─────────────────────────────┐   │
    │ │ base_score, score_breakdown  │   │
    │ │ ai_analysis (JSON)           │   │
    │ │ price_comparison (JSON)      │   │
    │ │ verdict (ENUM)               │   │
    │ │ margin_percent, profit_uah   │   │
    │ │ risk_score, status           │   │
    │ └─────────────────────────────┘   │
    └──────┬──────────────┬─────────────┘
           │ 1:N          │ 1:N
           ▼              ▼
    ┌────────────┐  ┌──────────────┐
    │PriceSource │  │TelegramAlert │
    │ platform   │  │ message      │
    │ price      │  │ sent_at      │
    │ currency   │  └──────────────┘
    └────────────┘
```

### OlxAd

| Поле | Тип | Опис |
|------|-----|------|
| olx_id | string (UNIQUE) | ID з URL оголошення |
| title | string(500) | Заголовок |
| price | int | Ціна в UAH |
| currency | string(10) | Завжди 'UAH' |
| description | longtext | Повний текст |
| raw_data | JSON | Сирі дані парсингу |
| url | string(1000) | Посилання на OLX |
| photos_count | int | Кількість фото |
| category | string(255) | Завжди 'coins' |
| seller_id | string(255) | ID продавця |
| seller_name | string(255) | Ім'я продавця |
| seller_ads_count | int | К-сть оголошень продавця на OLX |
| seller_rating | decimal(3,2) | Рейтинг продавця |
| status | enum | active / sold / removed |
| published_at | datetime | Дата публікації на OLX |
| first_seen_at | datetime | Коли вперше спарсили |
| last_updated_at | datetime | Останнє оновлення |
| removed_at | datetime | Дата видалення |

**Scopes:** `active()`, `coins()`, `unanalyzed()`
**Relations:** `latestAnalysis()`, `analyses()`, `sellerProfile()`

### CoinAnalysis

| Поле | Тип | Опис |
|------|-----|------|
| olx_ad_id | FK | Зв'язок з оголошенням |
| base_score | int | Евристичний score (0-100) |
| score_breakdown | JSON | Детальний розклад score |
| ai_analysis | JSON | Відповідь AI-аналізатора |
| price_comparison | JSON | Результат порівняння цін |
| verdict | enum | GOLD/GOOD/OK/PASS/SKIP/UNKNOWN/ERROR |
| margin_percent | decimal | Маржа у відсотках |
| profit_uah | decimal | Потенційний прибуток у грн |
| risk_score | int | Ризик (0-100) |
| status | enum | pending/analyzing/completed/failed/skipped |
| analyzed_at | datetime | Час завершення аналізу |

**Relations:** `olxAd()`, `priceSources()`

### SellerProfile

| Поле | Тип | Опис |
|------|-----|------|
| seller_id | string (UNIQUE) | ID продавця з OLX |
| seller_name | string | Ім'я |
| seller_rating | decimal | Рейтинг |
| olx_ads_count | int | Загальна к-сть оголошень на OLX |
| db_ads_count | int | К-сть оголошень у нашій БД |
| analyzed_count | int | Скільки проаналізовано |
| skip/pass/ok/good/gold_count | int | Розподіл вердиктів |
| avg_base_score | float | Середній base_score |
| is_dealer | bool | Позначка дилера |
| last_seen_at | datetime | Остання активність |

**Relations:** `ads()`

### PriceSource

| Поле | Тип | Опис |
|------|-----|------|
| coin_analysis_id | FK | Зв'язок з аналізом |
| platform | string | numista / ebay / catawiki |
| title | string | Назва знайденого лоту |
| price | decimal | Ціна |
| currency | string | USD / EUR / UAH |
| url | string | Посилання |
| raw_data | JSON | Сирі дані |
| fetched_at | datetime | Час запиту |

**Relations:** `analysis()`
