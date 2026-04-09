# Процеси та потоки

## 1. Парсинг OLX (olx:parse)

### Діаграма послідовності

```
Scheduler          ParseOlxCoinsCommand     OlxSearchFetcher     OlxHtmlParser
    │                      │                       │                    │
    │──щогодини───────────►│                       │                    │
    │                      │                       │                    │
    │                      │──fetchCategory()─────►│                    │
    │                      │                       │──HTTP GET page 1──►│ OLX.ua
    │                      │                       │◄──HTML─────────────│
    │                      │                       │──delay 2-5s        │
    │                      │                       │──HTTP GET page 2──►│
    │                      │                       │◄──HTML─────────────│
    │                      │◄──[html1, html2]──────│                    │
    │                      │                       │                    │
    │                      │──parseSearchResults()─┼───────────────────►│
    │                      │◄──[{url,title,price}]─┼────────────────────│
    │                      │                       │                    │

NumismaticFilter   OlxDetailsFetcher        OlxAdSaver
    │                      │                       │
    │◄─filterListings()────│                       │
    │──[нумізматика]──────►│                       │
    │                      │                       │
    │              FOR EACH listing:                │
    │                      │──fetch(url)──────────►│ OLX.ua
    │                      │◄──details─────────────│
    │                      │                       │
    │                      │──save(listing,details)┤
    │                      │                       │──isNumismatic? ✓
    │                      │                       │──<14 днів?     ✓
    │                      │                       │──не дилер?     ✓
    │                      │                       │──updateOrCreate(olx_ads)
    │                      │                       │──updateProfile(seller)
    │                      │◄──'created'───────────│
    │                      │                       │
    │              IF --analyze:                    │
    │                      │──AnalyzeCoinAdJob::dispatch()
```

### Фільтри парсингу (порядок)

```
Категорія OLX (104 оголошення)
    │
    ▼ NumismaticFilter (title keywords)
Нумізматика (~18 оголошень)
    │
    ▼ OlxAdSaver: isNumismatic (title + description)
    ▼ OlxAdSaver: MAX_AD_AGE_DAYS = 14
    ▼ OlxAdSaver: DEALER_THRESHOLD > 100 ads
    ▼ OlxAdSaver: SellerProfile.is_dealer
Збережено в БД (~1-5 оголошень)
```

---

## 2. Аналіз монети (AnalyzeCoinAdJob)

### Діаграма послідовності

```
Queue Worker       AnalyzeCoinAdJob     CoinBaseScorer      AI Analyzer
    │                      │                   │                  │
    │──dequeue job────────►│                   │                  │
    │                      │                   │                  │
    │                      │──scoreDetailed()─►│                  │
    │                      │                   │──early exits?    │
    │                      │                   │  (fake/expert/   │
    │                      │                   │   old/repost/    │
    │                      │                   │   no_photos/     │
    │                      │                   │   price_too_high)│
    │                      │◄──{total, ...}────│                  │
    │                      │                   │                  │
    │                IF score < 40:             │                  │
    │                      │──CoinAnalysis::create(status=skipped)│
    │                      │──return                              │
    │                                                             │
    │                IF score >= 40:                               │
    │                      │──CoinAnalysis::create(status=analyzing)
    │                      │                                      │
    │                      │──analyze()──────────────────────────►│
    │                      │                   API: Claude/Gemini │
    │                      │◄──{coin_type, rarity, price_usd...}──│
    │                      │                                      │

PriceComparisonEngine   NumistaFetcher      TelegramNotifier
    │                      │                       │
    │◄─analyze()───────────│                       │
    │                      │                       │
    │──search()───────────►│                       │
    │                      │──Numista API──►│ numista.com
    │                      │◄──coin types───│
    │                      │──estimatePrice()      │
    │◄──{prices, melt}─────│                       │
    │                      │                       │
    │──calculate margin                            │
    │──determine verdict                           │
    │──update CoinAnalysis                         │
    │                                              │
    │     IF verdict == GOLD or GOOD:              │
    │──────────────notify()───────────────────────►│
    │                                              │──Telegram Bot API
    │                                              │──save telegram_alerts
```

### CoinBaseScorer — Early Exits

```
┌─────────────────────────────────────┐
│         Вхід: OlxAd                  │
└──────────────┬──────────────────────┘
               ▼
      Вже проаналізовано? ──YES──► score=0 (already_analyzed)
               │ NO
               ▼
      Репост (seller+price+title)? ──YES──► score=0 (repost)
               │ NO
               ▼
      Fake words (копія, сувенір)? ──YES──► score=0 (fake_word)
               │ NO
               ▼
      Немає фото? ──YES──► score=0 (no_photos)
               │ NO
               ▼
      Ціна > 50 000 грн? ──YES──► score=0 (price_too_high)
               │ NO
               ▼
      Старше 14 днів? ──YES──► score=0 (too_old)
               │ NO
               ▼
      Expert words (UNC, proof)? ──YES──► score=0 (expert_word)
               │ NO
               ▼
      Catalog words? ──YES──► score=0 (catalog_word)
               │ NO
               ▼
      Relist words? ──YES──► score=0 (relist_word)
               │ NO
               ▼
┌─────────────────────────────────────┐
│     Композитний scoring (0-100)      │
│                                      │
│  + Price score    (-20..+25)         │
│  + Description    (-25..+20)         │
│  + Keywords       (-15..+85)         │
│  + Photos         (-15..+10)         │
│  + Age            (-30..0)           │
│  + Seller         (-50..+10)         │
│  = Total (clamped 0-100)             │
└─────────────────────────────────────┘
```

### Verdict логіка (PriceComparisonEngine)

```
AI authenticity_risk == HIGH? → SKIP

Numista melt value:
  Срібло: вага × чистота × $1.00/г × 2.5
  Золото: вага × чистота × $97.00/г × 1.5
  Платина: вага × чистота × $32.00/г × 1.5

market_price → convert to UAH (FixedExchangeRate)
margin = ((market - olx_price) / market) × 100

risk_score = sum of:
  margin > 300%:        +25
  margin > 500%:        +25
  LOW description:      +20
  rarity < 3:           +15
  seller_ads < 5:       +20
  seller_rating < 4.5:  +15
  photos < 3:           +15

┌─────────────────────────────────────────┐
│  margin >= 400% AND risk < 40%  → GOLD  │
│  margin >= 200% AND risk < 60%  → GOOD  │
│  margin >= 100%                 → OK    │
│  margin >= 50%                  → PASS  │
│  margin < 50% OR risk > 70%    → SKIP  │
│  no price data                  → UNKNOWN│
└─────────────────────────────────────────┘
```

---

## 3. Планувальник (routes/console.php)

```
┌─────────────────────────────────────────────────────┐
│              olx-coin-scheduler                       │
│         php artisan schedule:work                     │
│                                                      │
│  Кожну хвилину перевіряє розклад:                    │
│                                                      │
│  ┌───────────────────────────────────────────────┐   │
│  │ ЩОГОДИНИ                                       │   │
│  │ olx:parse --category --limit=40 --analyze     │   │
│  │ (withoutOverlapping)                           │   │
│  └───────────────────────────────────────────────┘   │
│                                                      │
│  ┌───────────────────────────────────────────────┐   │
│  │ ЩОДЕННО (опівночі)                            │   │
│  │ • DELETE olx_ads WHERE created_at < 90d       │   │
│  │ • DELETE coin_analyses WHERE verdict           │   │
│  │     IN (SKIP,PASS) AND created_at < 14d       │   │
│  │ • DELETE coin_analyses WHERE verdict=OK        │   │
│  │     AND created_at < 30d                       │   │
│  │ • DELETE failed_jobs WHERE failed_at < 7d      │   │
│  └───────────────────────────────────────────────┘   │
└─────────────────────────────────────────────────────┘
```

---

## 4. Queue Worker (olx-coin-queue)

```
┌──────────────────────────────────────────┐
│           olx-coin-queue                  │
│  php artisan queue:work database          │
│         --tries=2 --backoff=60,300        │
│                                           │
│  Безперервний цикл:                       │
│                                           │
│  1. SELECT FROM jobs                      │
│     WHERE available_at <= now()           │
│     FOR UPDATE SKIP LOCKED               │
│                                           │
│  2. Десеріалізація payload                │
│     → AnalyzeCoinAdJob($ad)              │
│                                           │
│  3. Виконання handle()                    │
│     → CoinBaseScorer                      │
│     → AI (Gemini/Claude) ~15-25с          │
│     → NumistaFetcher                      │
│     → TelegramNotifier                    │
│                                           │
│  4. Успіх → DELETE FROM jobs              │
│     Помилка → attempts++ →               │
│       backoff 60с → retry                 │
│       backoff 300с → retry                │
│       max 2 → INSERT failed_jobs          │
│                                           │
│  restart: unless-stopped                  │
└──────────────────────────────────────────┘
```
