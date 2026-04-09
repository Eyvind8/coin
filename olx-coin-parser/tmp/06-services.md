# Сервіси — детальний опис

## Карта сервісів

```
app/Services/
├── Analyzers/
│   ├── CoinBaseScorer.php         → евристичне оцінювання (score 0-100)
│   ├── ClaudeAiAnalyzer.php       → AI-аналіз через Anthropic Claude API
│   ├── GeminiAiAnalyzer.php       → AI-аналіз через Google Gemini API
│   └── NullCoinAnalyzer.php       → заглушка (AI вимкнено)
├── Parsers/
│   ├── OlxSearchFetcher.php       → HTTP-запити до OLX (пошук/категорія)
│   ├── OlxHtmlParser.php          → HTML → структуровані дані
│   ├── OlxDetailsFetcher.php      → оркестрація fetch+parse для деталей
│   ├── OlxAdSaver.php             → збереження в БД з фільтрацією
│   ├── NumismaticFilter.php       → фільтр нумізматики по ключовим словам
│   └── SellerProfileUpdater.php   → оновлення профілю продавця
├── PriceComparison/
│   ├── PriceComparisonEngine.php  → оркестрація порівняння цін + verdict
│   └── NumistaFetcher.php         → Numista API (melt value розрахунок)
├── Exchange/
│   └── FixedExchangeRate.php      → статичні курси USD/EUR/UAH
└── Notifications/
    └── TelegramNotifier.php       → Telegram Bot API алерти
```

---

## Analyzers

### CoinBaseScorer
**Файл:** `app/Services/Analyzers/CoinBaseScorer.php`
**Інтерфейс:** `CoinScorerInterface`

Швидке евристичне оцінювання оголошення без зовнішніх API-запитів.

**Константи:**
- `MIN_SCORE = 40` — поріг для детального аналізу
- `MAX_AD_AGE_DAYS = 14` — максимальний вік оголошення

**10 категорій ключових слів:**

| Категорія | Приклади | Ефект |
|-----------|---------|-------|
| FAKE_WORDS | копія, реплика, сувенір | early exit |
| EXPERT_WORDS | UNC, proof, нумізмат | early exit |
| CATALOG_WORDS | по каталогу, каталожна ціна | early exit |
| RELIST_WORDS | перевиставляю, знижую ціну | early exit |
| QUANTITY_WORDS | набір, колекція, лот, альбом | +20 |
| UNSURE_WORDS | не розбираюсь, спадщина | +15 |
| URGENCY_WORDS | терміново, швидко | +15 |
| VALUE_WORDS | СРСР, монета, серебро, золота | +20 |
| RARE_ERA_WORDS | 1700-1890, рубль, полтина | +15 |
| BARGAIN_WORDS | торг, договоримось | -15 |

**Компоненти scoring:**

| Компонент | Діапазон | Логіка |
|-----------|---------|--------|
| Price | -20..+25 | <200грн=+25, <500=+15, >=5000=-20 |
| Description | -25..+20 | <20слів=+20, >100слів=-25 |
| Keywords | -15..+85 | Сума бонусів за знайдені категорії |
| Photos | -15..+10 | >=3=+10, >8=-15 |
| Age | -30..0 | >30д=-30, >14д=-15 |
| Seller | -50..+10 | dealer=-50, <5ads=+10, >100ads=-40 |

---

### ClaudeAiAnalyzer
**Файл:** `app/Services/Analyzers/ClaudeAiAnalyzer.php`
**Інтерфейс:** `CoinAnalyzerInterface`

**API:** `https://api.anthropic.com/v1/messages`
**Модель:** `claude-sonnet-4-6` (конфігурується)
**Timeout:** 60 секунд

**Вхід:** OlxAd (title, description, price, photos_count)
**Вихід (JSON):**
```json
{
  "coin_type": "1 рубль Росія 1897",
  "year": 1897,
  "material": "silver",
  "rarity": 7,
  "authenticity_risk": "LOW",
  "description_quality": "MEDIUM",
  "seller_knowledge": "LOW",
  "estimated_western_price_usd": 150,
  "search_query_ebay": "Russia 1 ruble 1897 silver",
  "recommendations": ["Перевірити вагу", "Порівняти з каталогом"],
  "warnings": []
}
```

---

### GeminiAiAnalyzer
**Файл:** `app/Services/Analyzers/GeminiAiAnalyzer.php`
**Інтерфейс:** `CoinAnalyzerInterface`

**API:** `https://generativelanguage.googleapis.com/v1beta/models`
**Модель:** `gemini-1.5-flash` (конфігурується)
**Timeout:** 120 секунд
**Особливість:** JSON mode + UTF-8 fallback мініфікація

Той самий формат відповіді що й Claude.

---

## Parsers

### OlxSearchFetcher
**Файл:** `app/Services/Parsers/OlxSearchFetcher.php`

HTTP-клієнт для OLX з анти-бот захистом.

**Два режими:**
1. `fetchListings($query, $limit)` — пошук за ключовим словом
2. `fetchCategory($url, $limit)` — парсинг категорії

**Анти-бот:**
- 8 User-Agent ротацій (Chrome, Firefox, Safari, Edge)
- 5 Accept-Language ротацій
- Random delay 2-5с між запитами
- Retry з delay 5-10с
- Referer header (google.com)
- Sec-Fetch-* headers

**Обмеження:** максимум 2 сторінки, 3 спроби, 40 записів/сторінку

---

### OlxHtmlParser
**Файл:** `app/Services/Parsers/OlxHtmlParser.php`

**Парсинг пошукових результатів:**
- Селектор: `[data-cy="l-card"]`
- Витягує: url (href), title (h4/h6), price (data-testid="ad-price")

**Парсинг сторінки оголошення:**
- OLX = SPA → витягує `__PRERENDERED_STATE__` JSON
- Fallback: DOM parsing
- Витягує: title, price, description, photos_count, seller_id/name/ads_count/rating, published_at

---

### NumismaticFilter
**Файл:** `app/Services/Parsers/NumismaticFilter.php`

Перевіряє чи оголошення — нумізматика.

**21 ключове слово** (UA+RU):
```
монет, монета, монети, банкнот, купюр, бона, боністик,
медаль, медалі, орден, жетон, злиток, слиток,
нумізмат, нумизмат, рубль, рублів, полтина,
копійка, копейка, карбованець, карбованці, дукат, талер,
аверс, реверс
```

**Методи:**
- `isNumismatic(title, description)` → bool
- `filterListings(listings)` → відфільтрований масив

---

### OlxAdSaver
**Файл:** `app/Services/Parsers/OlxAdSaver.php`

**Ланцюжок перевірок перед збереженням:**
1. NumismaticFilter → `skipped_not_numismatic`
2. Age check (>14 днів) → `skipped_too_old`
3. Dealer check (>100 ads на OLX або is_dealer в БД) → `skipped_dealer`
4. `OlxAd::updateOrCreate()` → `created` / `updated`
5. `SellerProfileUpdater::updateFromAd()`

---

### SellerProfileUpdater
**Файл:** `app/Services/Parsers/SellerProfileUpdater.php`

Відстежує статистику продавців.

**Методи:**
- `updateFromAd()` — db_ads_count++, last_seen_at, is_dealer check
- `updateFromRawData()` — для дилерів (тільки профіль)
- `updateFromAnalysis()` — verdict counts (skip/pass/ok/good/gold), avg_base_score

**Логіка is_dealer:** `olx_ads_count > 50 || db_ads_count > 20`

---

## PriceComparison

### PriceComparisonEngine
**Файл:** `app/Services/PriceComparison/PriceComparisonEngine.php`

Оркестрація порівняння цін + визначення вердикту.

**Процес:**
1. Отримати AI аналіз (якщо немає)
2. HIGH authenticity_risk → SKIP
3. Зібрати ціни з усіх PriceFetcher'ів
4. Медіана цін → конвертація в UAH
5. Маржа = ((market - olx) / market) × 100
6. Risk score (0-100)
7. Verdict за таблицею

---

### NumistaFetcher
**Файл:** `app/Services/PriceComparison/NumistaFetcher.php`
**Інтерфейс:** `PriceFetcherInterface`

**API:** `https://api.numista.com/v3`
**Кеш:** 24 години (Redis)

**Spot prices:**
| Метал | $/грам | Множник |
|-------|--------|---------|
| Срібло | $1.00 | ×2.5 |
| Золото | $97.00 | ×1.5 |
| Платина | $31.00 | ×1.5 |

**Формула:** `вага × чистота × spot_price × множник`

---

## Exchange

### FixedExchangeRate
**Файл:** `app/Services/Exchange/FixedExchangeRate.php`
**Інтерфейс:** `ExchangeRateInterface`

**Курси:**
| Пара | Курс |
|------|------|
| USD → UAH | 41.50 |
| EUR → UAH | 45.00 |
| EUR → USD | 1.08 |

---

## Notifications

### TelegramNotifier
**Файл:** `app/Services/Notifications/TelegramNotifier.php`
**Інтерфейс:** `AlertNotifierInterface`

**API:** `https://api.telegram.org/bot{token}/sendMessage`

Надсилає алерт тільки для GOLD та GOOD вердиктів.

**Формат повідомлення:**
```
🔥 GOLD: 1 рубль 1897 (срібло)
💰 OLX: 300 грн → Ринок: ~6 200 грн
📈 Маржа: 1967% | Профіт: 5 900 грн
⚠️ Ризик: 25/100
🔗 https://www.olx.ua/...
```
