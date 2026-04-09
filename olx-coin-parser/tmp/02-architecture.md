# Архітектура

## Діаграма компонентів

```
┌─────────────────────────────────────────────────────────────────────┐
│                         Docker Compose                               │
│                                                                      │
│  ┌──────────┐  ┌──────────┐  ┌───────────┐  ┌───────┐  ┌─────────┐│
│  │ olx-coin │  │ olx-coin │  │ olx-coin  │  │ MySQL │  │  Redis  ││
│  │   -app   │  │  -queue  │  │-scheduler │  │  8.0  │  │    7    ││
│  │ :8000    │  │          │  │           │  │ :33061│  │ :63791  ││
│  └────┬─────┘  └────┬─────┘  └─────┬─────┘  └───┬───┘  └────┬────┘│
│       │              │              │             │           │      │
│       └──────────────┴──────────────┴─────────────┴───────────┘      │
│                          olx-net (bridge)                            │
└─────────────────────────────────────────────────────────────────────┘
```

## Діаграма потоку даних

```
                    ┌──────────────┐
                    │   OLX.ua     │
                    │  (website)   │
                    └──────┬───────┘
                           │ HTTP (Guzzle + User-Agent rotation)
                           ▼
                ┌─────────────────────┐
                │  OlxSearchFetcher   │ ← fetchCategory() або fetchListings()
                │  (HTML сторінки)    │
                └──────────┬──────────┘
                           │
                           ▼
                ┌─────────────────────┐
                │   OlxHtmlParser     │ ← parseSearchResults() → [url, title, price]
                │  (DomCrawler)       │ ← parseAdDetails() → повні деталі
                └──────────┬──────────┘
                           │
                           ▼
                ┌─────────────────────┐
                │  NumismaticFilter   │ ← filterListings() — тільки нумізматика
                │  (keyword match)    │
                └──────────┬──────────┘
                           │
                           ▼
                ┌─────────────────────┐
                │  OlxDetailsFetcher  │ ← fetch(url) → повні деталі оголошення
                │  (per-ad HTTP)      │
                └──────────┬──────────┘
                           │
                           ▼
                ┌─────────────────────┐
                │     OlxAdSaver      │ ← Перевірки: нумізматика? <14 днів? не дилер?
                │  (updateOrCreate)   │ → olx_ads + seller_profiles
                └──────────┬──────────┘
                           │ dispatch()
                           ▼
              ┌────────────────────────┐
              │   AnalyzeCoinAdJob     │  ← Queue worker (olx-coin-queue)
              │   (async processing)   │
              └────────────┬───────────┘
                           │
              ┌────────────┼─────────────────┐
              ▼            ▼                  ▼
     ┌──────────────┐ ┌──────────────┐ ┌──────────────────┐
     │CoinBaseScorer│ │ AI Analyzer  │ │PriceComparison   │
     │ (score 0-100)│ │Claude/Gemini │ │Engine + Numista   │
     │score<40=SKIP │ │  /Null       │ │ (melt value)     │
     └──────┬───────┘ └──────┬───────┘ └────────┬─────────┘
            │                │                   │
            └────────────────┴───────────────────┘
                             │
                             ▼
                   ┌───────────────────┐
                   │   CoinAnalysis    │ ← verdict, margin, profit, risk
                   │   (MySQL row)     │
                   └─────────┬─────────┘
                             │
                             ▼
                  ┌────────────────────┐
                  │ TelegramNotifier   │ ← тільки GOLD та GOOD
                  │ (Bot API)          │
                  └────────────────────┘
                             │
                             ▼
                     📱 Telegram чат
```

## Шари архітектури

```
┌─────────────────────────────────────────┐
│           Console Commands              │  ← olx:parse, olx:analyze
├─────────────────────────────────────────┤
│               Jobs                      │  ← AnalyzeCoinAdJob (async)
├─────────────────────────────────────────┤
│            Services                     │  ← бізнес-логіка
│  ┌──────────┐ ┌──────────┐ ┌─────────┐ │
│  │Analyzers │ │ Parsers  │ │  Price  │ │
│  │          │ │          │ │Comparison│ │
│  ├──────────┤ ├──────────┤ ├─────────┤ │
│  │Exchange  │ │Notificat.│ │         │ │
│  └──────────┘ └──────────┘ └─────────┘ │
├─────────────────────────────────────────┤
│          Contracts (Interfaces)         │  ← 7 інтерфейсів для DI
├─────────────────────────────────────────┤
│             Models (ORM)                │  ← OlxAd, CoinAnalysis, etc.
├─────────────────────────────────────────┤
│         MySQL 8.0 + Redis 7            │  ← persistence layer
└─────────────────────────────────────────┘
```

## Dependency Injection (AppServiceProvider)

```
CoinScorerInterface        → CoinBaseScorer
ExchangeRateInterface      → FixedExchangeRate
AlertNotifierInterface     → TelegramNotifier
CoinAnalyzerInterface      → ClaudeAiAnalyzer     (AI_PROVIDER=claude)
                           → GeminiAiAnalyzer     (AI_PROVIDER=gemini)
                           → NullCoinAnalyzer     (AI_PROVIDER=null)
PriceComparisonEngine      → [NumistaFetcher] + AI + Exchange
```

## Принципи

- **SOLID** — кожен сервіс = одна відповідальність
- **Strategy Pattern** — AI-аналізатори взаємозамінні через інтерфейс
- **Queue-based** — важкі операції (AI, HTTP) виконуються асинхронно
- **Constructor Injection** — всі залежності через конструктор, ніяких `new` всередині класів
