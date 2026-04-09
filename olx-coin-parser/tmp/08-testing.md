# Тестування

## Конфігурація (phpunit.xml)

```
DB_CONNECTION = sqlite       ← in-memory, не торкається MySQL
DB_DATABASE   = :memory:
QUEUE_CONNECTION = sync      ← джоби виконуються одразу
CACHE_STORE   = array        ← кеш в пам'яті
```

**Тести безпечні** — ніколи не торкаються реальної БД.

## Команда запуску

```bash
docker exec -i olx-coin-app sh -c "vendor/bin/phpunit -c phpunit.xml"
# Один тест:
docker exec -i olx-coin-app sh -c "vendor/bin/phpunit -c phpunit.xml --filter=TestName"
```

**Ніколи не використовувати** `php artisan test` — обходить конфіг безпеки.

---

## Структура тестів

```
tests/
├── TestCase.php                          ← базовий клас (Laravel)
├── Unit/
│   ├── ExampleTest.php                   ← smoke test
│   └── CoinBaseScorerTest.php            ← 62 тести (основний)
├── Feature/
│   ├── ExampleTest.php                   ← HTTP smoke test
│   └── SystemDiagnosticTest.php          ← системна діагностика
└── Integration/
    ├── ClaudeAnalyzerIntegrationTest.php ← реальний API Claude
    └── GeminiAnalyzerIntegrationTest.php ← реальний API Gemini
```

---

## Unit: CoinBaseScorerTest (62 тести)

Найбільший тестовий файл. Покриває всю евристичну логіку.

### Early Exit тести

| Тест | Перевіряє |
|------|-----------|
| `test_returns_zero_for_fake_keywords_*` (×4) | копія, реплика, сувенір (UA/RU) |
| `test_returns_zero_for_expert_keywords` | UNC, proof, нумізмат |
| `test_returns_zero_for_catalog_keywords` | по каталогу |
| `test_returns_zero_for_relist_keywords` | перевиставляю |
| `test_returns_zero_when_no_photos` | photos_count = 0 |
| `test_returns_zero_when_price_over_50000` | price > 50000 |
| `test_returns_zero_when_ad_older_than_14_days` | published_at > 14d |
| `test_returns_zero_when_already_analyzed` | CoinAnalysis exists (completed) |
| `test_does_not_block_pending_analysis` | CoinAnalysis exists (pending) → OK |

### Price Scoring тести

| Тест | Перевіряє |
|------|-----------|
| `test_cheap_ad_under_200_gets_25_bonus` | <200 = +25 |
| `test_ad_200_to_499_gets_15_bonus` | 200-499 = +15 |
| `test_expensive_ad_over_5000_gets_penalty` | >=5000 = -20 |
| `test_boundary_price_50000_*` (×3) | граничні: 49999, 50000, 50001 |

### Description Scoring тести

| Тест | Перевіряє |
|------|-----------|
| `test_short_description_under_20_words_bonus` | <20 слів = +20 |
| `test_medium_description_20_to_49_words_bonus` | 20-49 = +10 |
| `test_long_description_over_100_words_penalty` | >100 = -25 |
| `test_null_description_*` | null/empty → без штрафу |

### Keyword тести

| Тест | Перевіряє |
|------|-----------|
| `test_quantity_keywords_*` (×2) | набор, набір = +20 |
| `test_collection_keywords` | колекція = +20 |
| `test_unsure_keywords_*` (×3) | не разбираюсь, спадщина = +15 |
| `test_urgency_keywords_*` (×2) | срочно, терміново = +15 |
| `test_value_keywords_*` (×6) | серебро, СРСР, монети, рублі = +20 |
| `test_rare_era_keywords` | 1800-1890, рубль = +15 |
| `test_bargain_penalty` | торг = -15 |

### Photo Scoring тести

| Тест | Перевіряє |
|------|-----------|
| `test_3_to_8_photos_bonus` | >=3 = +10 |
| `test_over_8_photos_penalty` | >8 = -15 |
| `test_exactly_3_*` / `test_exactly_8_*` | граничні значення |

### Seller Scoring тести

| Тест | Перевіряє |
|------|-----------|
| `test_dealer_profile_heavy_penalty` | is_dealer = -50 |
| `test_new_seller_bonus` | <5 ads = +10 |
| `test_power_seller_penalty` | >100 ads = -40 |
| `test_poor_history_penalty` | avg_score <30 = -10 |
| `test_high_rating_penalty` | rating >4.8 = -5 |
| `test_no_seller_id` | null → без краші |

### Repost Detection тести

| Тест | Перевіряє |
|------|-----------|
| `test_same_seller_price_title_is_repost` | score = 0 |
| `test_same_seller_different_price_not_repost` | score > 0 |

### Score Clamping тести

| Тест | Перевіряє |
|------|-----------|
| `test_score_max_100` | upper bound |
| `test_score_min_0` | lower bound |

### Combination тести

| Тест | Перевіряє |
|------|-----------|
| `test_ideal_ad_scores_high` | cheap + short desc + value keywords → 60+ |
| `test_junk_ad_scores_low` | expensive + long desc + no keywords → <40 |

---

## Feature: SystemDiagnosticTest

Перевіряє здоров'я всієї системи.

| Група | Тести |
|-------|-------|
| **Database** | MySQL alive, basic query, version, tables exist, columns exist |
| **Redis** | Connection, set/get operations |
| **Cache** | Store operations |
| **Queue** | Connection = database, jobs table accessible |
| **DI Container** | CoinScorerInterface, ExchangeRateInterface, CoinAnalyzerInterface, AlertNotifierInterface, PriceComparisonEngine |
| **Exchange Rate** | USD→UAH conversion, same currency |
| **Configuration** | APP_KEY, Anthropic config, Telegram config |
| **Application** | Boot, homepage 200 |

---

## Integration тести

Реальні HTTP-запити до AI API. Запускаються окремо, потребують ключі.

### ClaudeAnalyzerIntegrationTest
```bash
# Потрібен ANTHROPIC_API_KEY в .env
docker exec -i olx-coin-app sh -c "vendor/bin/phpunit tests/Integration/ClaudeAnalyzerIntegrationTest.php"
```
Створює тестовий OlxAd → відправляє в Claude → перевіряє формат відповіді.

### GeminiAnalyzerIntegrationTest
```bash
# Потрібен GEMINI_API_KEY в .env
docker exec -i olx-coin-app sh -c "vendor/bin/phpunit tests/Integration/GeminiAnalyzerIntegrationTest.php"
```
Аналогічно, але через Gemini API.

---

## Factories (database/factories/)

### OlxAdFactory

| State | Використання |
|-------|-------------|
| `cheap()` | price = 100 |
| `expensive()` | price = 60000 |
| `pricedAt(int)` | конкретна ціна |
| `withFakeKeyword()` | "Сувенирная монета" |
| `withExpertKeyword()` | "UNC нумізматика" |
| `withCatalogKeyword()` | "по каталогу" |
| `withRelistKeyword()` | "перевиставляю" |
| `oldAd(days)` | published_at = now - days |
| `recentAd(days)` | published_at = now - days |
| `noPhotos()` | photos_count = 0 |
| `manyPhotos()` | photos_count = 10 |
| `shortDescription()` | "Монета." |
| `longDescription()` | 110 слів |
| `withSeller(id)` | конкретний seller_id |
| `withNoSellerId()` | seller_id = null |

### CoinAnalysisFactory

| State | Використання |
|-------|-------------|
| `completed()` | status=completed, verdict=OK |
| `failed()` | status=failed |

### SellerProfileFactory

| State | Використання |
|-------|-------------|
| `dealer()` | is_dealer=true, 200-1000 ads |
| `powerSeller()` | 101-500 ads, not dealer |
| `newSeller()` | 1-4 ads |
| `withPoorHistory()` | avg_score=20 |
| `highRating()` | rating=4.9 |

---

## Статистика

| Метрика | Значення |
|---------|---------|
| Всього тестів | 84 |
| Assertions | 111 |
| Unit | 63 |
| Feature | 19 |
| Integration | 2 |
| Factories | 4 (OlxAd, CoinAnalysis, SellerProfile, User) |
| Час виконання | ~0.7с (без integration) |
