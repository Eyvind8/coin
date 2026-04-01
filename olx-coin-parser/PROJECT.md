# OLX Coin Parser — Опис проєкту

## Бізнес-мета

Знаходити недооцінені монети на [OLX.ua](https://www.olx.ua):
1. Збирати оголошення кожні 10 хвилин
2. Фільтрувати дилерів ще на етапі збереження — не витрачати ресурси взагалі
3. Фільтрувати решту правиловим скорером (без AI)
4. Аналізувати перспективні оголошення через Claude AI
5. Порівнювати ціну OLX з ринковими цінами на eBay і Catawiki
6. Надсилати Telegram-алерт при маржі > 200% (GOOD) або > 400% (GOLD)

**Чому це працює:** Продавці на OLX часто не знають реальної вартості успадкованих або знайдених монет. AI + порівняння цін виявляє оголошення, де ціна OLX суттєво нижча за міжнародну ринкову ціну.

---

## Потік даних

```
┌─────────────────────────────────────────────────────────────────┐
│ Планувальник (кожні 10 хв)                                      │
│   olx:parse --query=монеты --limit=30 --analyze                 │
└──────────────────────┬──────────────────────────────────────────┘
                       │
                       ▼
┌─────────────────────────────────────────────────────────────────┐
│ OLX Парсер (4 класи)                                            │
│   OlxSearchFetcher  →  OlxHtmlParser  →  OlxDetailsFetcher     │
│                                          ↓                      │
│                                       OlxAdSaver                │
│                                          │                      │
│                          ┌───────────────┴──────────────┐       │
│                          ▼                              ▼       │
│                    дилер? → skip             зберегти в olx_ads │
│                    (seller_ads_count>100      + оновити         │
│                     або is_dealer=true)        seller_profiles  │
└──────────────────────┬──────────────────────────────────────────┘
                       │ dispatch AnalyzeCoinAdJob
                       ▼
┌─────────────────────────────────────────────────────────────────┐
│ AnalyzeCoinAdJob (воркер черги)                                 │
│                                                                 │
│  1. CoinBaseScorer.score() → score < 40 → SKIP (без AI)        │
│                                                                 │
│  2. ClaudeAiAnalyzer.analyze() → coin_analyses.ai_analysis     │
│     • coin_type, year, material, rarity                        │
│     • authenticity_risk (LOW/MEDIUM/HIGH)                       │
│     • estimated_western_price_usd                               │
│     • search_query_ebay                                         │
│                                                                 │
│  3. PriceComparisonEngine.analyze()                             │
│     • EbayScrapingFetcher.search(query)                         │
│     • CatawikiScrapingFetcher.search(query)                     │
│     • FixedExchangeRate.convert(EUR/USD → UAH)                  │
│     • розрахунок медіанної ринкової ціни                        │
│     • margin = (market_uah - olx_price) / market_uah * 100     │
│     • risk_score = сума факторів ризику                         │
│                                                                 │
│  4. Призначення вердикту:                                       │
│     GOLD  = margin > 400% AND risk < 40                        │
│     GOOD  = margin > 200% AND risk < 60                        │
│     OK    = margin > 100%                                       │
│     PASS  = позитивна маржа, низька впевненість                 │
│     SKIP  = margin < 50% АБО risk > 70                         │
│                                                                 │
│  5. SellerProfileUpdater.updateFromAnalysis()                   │
│                                                                 │
│  6. якщо GOLD або GOOD → TelegramNotifier.notify()             │
└─────────────────────────────────────────────────────────────────┘
```

---

## Рівні вердиктів

| Вердикт | Маржа | Ризик | Дія |
|---------|-------|-------|-----|
| GOLD | > 400% | < 40 | Telegram-алерт негайно |
| GOOD | > 200% | < 60 | Telegram-алерт негайно |
| OK | > 100% | будь-який | Збережено, без алерту |
| PASS | > 0% | будь-який | Збережено, без алерту |
| SKIP | < 50% або HIGH ризик | > 70 | Відкинуто |
| UNKNOWN | Немає ринкових даних | — | Збережено для повторної спроби |

---

## Фільтр дилерів (OlxAdSaver)

Оголошення **не зберігається** в `olx_ads` і **не ставиться в чергу**, якщо:
- `seller_ads_count > 100` (видно одразу з лістингу OLX), АБО
- продавець є в `seller_profiles` з `is_dealer = true`

При цьому `seller_profiles` все одно оновлюється — список дилерів залишається актуальним.

---

## Логіка CoinBaseScorer

### Миттєвий 0 — без AI-виклику

| Умова | Причина |
|-------|---------|
| Вже є завершений аналіз (`coin_analyses.status = completed`) | Не витрачаємо токени повторно |
| Той самий title + price + seller_id вже проаналізований | Перевиставлення з новим olx_id |
| Текст містить слова-підробки | копия, реплика, сувенір, фальш, пластик... |
| `photos_count = 0` | Немає фото — підозріло |
| `price > 50000` | Занадто дорого, продавець знає ціну |
| Оголошення старше 60 днів | Мертве, завищена ціна |
| Нумізматичні терміни | UNC, XF, proof, нумізмат, мінт... — знає ціну |
| Каталогова ціна | по каталогу, каталожна... |
| Повторне виставлення | перевиставляю, знижую ціну... |

### Штрафи (від'ємні бали)

| Умова | Штраф |
|-------|-------|
| `is_dealer = true` у профілі | -50 |
| Оголошень на OLX: > 100 | -40 |
| Оголошень на OLX: > 50 | -25 |
| Оголошень на OLX: > 20 | -15 |
| Оголошень у нашій БД: > 30 | -30 |
| Оголошень у нашій БД: > 15 | -20 |
| Оголошень у нашій БД: > 5 | -10 |
| Середній score продавця < 30 (мін. 3 аналізи) | -10 |
| Рейтинг продавця > 4.8 | -5 |
| Вік оголошення 30–60 днів | -30 |
| Вік оголошення 14–30 днів | -15 |
| Ціна ≥ 5000 грн | -20 |
| Опис > 100 слів | -25 |
| Фото > 8 | -15 |
| Торг / договірна ціна | -15 |

### Бонуси (позитивні бали)

| Умова | Бонус |
|-------|-------|
| Ціна < 200 грн | +25 |
| Ціна < 500 грн | +15 |
| Ціна < 1000 грн | +5 |
| Опис < 20 слів | +20 |
| Опис < 50 слів | +10 |
| Ключові слова кількості (лот, набор, коллекция...) | +20 |
| Ключові слова цінності (СССР, серебро, царская...) | +20 |
| Слова невизначеності (не знаю, наследство, що це...) | +15 |
| Слова терміновості (срочно, уезжаю...) | +15 |
| Рідкісна епоха (УНР, 1800-і, рубль, гетьман...) | +15 |
| Фото ≥ 3 | +10 |
| Новий продавець < 5 оголошень на OLX | +10 |

**Score < 40 → пропускається (без виклику AI).**

---

## Профілі продавців (seller_profiles)

Окрема таблиця з накопиченою статистикою по кожному продавцю:

| Поле | Опис |
|------|------|
| `seller_id` | Унікальний ID з OLX |
| `olx_ads_count` | Кількість оголошень на OLX (з профілю) |
| `db_ads_count` | Скільки оголошень ми зберегли в БД |
| `analyzed_count` | Кількість проведених аналізів |
| `skip/pass/ok/good/gold_count` | Розбивка вердиктів |
| `avg_base_score` | Середній score по всіх оголошеннях |
| `is_dealer` | Прапор дилера (olx_ads > 50 або db_ads > 20) |
| `last_seen_at` | Остання зустріч в OLX |

**Оновлюється двічі:**
- `SellerProfileUpdater::updateFromAd()` — при кожному скрейпі
- `SellerProfileUpdater::updateFromAnalysis()` — після завершення аналізу

---

## Схема бази даних

### `olx_ads`
Сирі оголошення OLX (дилерські не зберігаються). Ключові поля:
- `olx_id` — унікальний ID з URL OLX
- `price` — ціна в гривнях
- `published_at` — дата публікації на OLX (з `__PRERENDERED_STATE__`)
- `status` — active / sold / removed
- `raw_data` — повний JSON з `__PRERENDERED_STATE__`

### `seller_profiles`
Профілі продавців з накопиченою статистикою. Один запис на продавця.

### `coin_analyses`
Один запис на один запуск аналізу. Ключові поля:
- `base_score` — правиловий пре-фільтр (0-100)
- `ai_analysis` — JSON від Claude
- `price_comparison` — JSON: ринкові ціни, маржа, вердикт
- `verdict` — SKIP / PASS / OK / GOOD / GOLD / UNKNOWN
- `margin_percent`, `risk_score`

### `price_sources`
Окремі цінові знахідки з eBay/Catawiki.

### `telegram_alerts`
Лог надісланих Telegram-повідомлень.

---

## Очищення БД (щоденно)

| Дані | Термін зберігання |
|------|------------------|
| `olx_ads` | 90 днів (каскадно видаляє аналізи і price_sources) |
| `coin_analyses` SKIP/PASS | 14 днів |
| `coin_analyses` OK | 30 днів |
| `coin_analyses` GOOD/GOLD | 90 днів (разом з оголошенням) |
| `telegram_alerts` | назавжди |
| `failed_jobs` | 7 днів |

---

## Нотатки щодо парсингу HTML OLX

OLX — це React SPA. Реальні дані вбудовані у вигляді `__PRERENDERED_STATE__` JSON в HTML.
`OlxHtmlParser::extractPrerenderedState()` витягує і декодує цей JSON.
DOM Crawler використовується як запасний варіант.

Дата публікації береться з полів `createdTime` або `lastRefreshTime` (Unix timestamp).

---

## Структура файлів

```
olx-coin-parser/
├── app/
│   ├── Contracts/              # 7 інтерфейсів
│   ├── Models/
│   │   ├── OlxAd.php
│   │   ├── CoinAnalysis.php
│   │   ├── PriceSource.php
│   │   └── SellerProfile.php
│   ├── Services/
│   │   ├── Parsers/
│   │   │   ├── OlxSearchFetcher.php
│   │   │   ├── OlxHtmlParser.php
│   │   │   ├── OlxDetailsFetcher.php
│   │   │   ├── OlxAdSaver.php          # фільтр дилерів на вході
│   │   │   └── SellerProfileUpdater.php # SRP: оновлення профілів
│   │   ├── Analyzers/
│   │   │   ├── CoinBaseScorer.php      # правиловий пре-фільтр
│   │   │   └── ClaudeAiAnalyzer.php
│   │   ├── PriceComparison/
│   │   │   ├── EbayScrapingFetcher.php
│   │   │   ├── CatawikiScrapingFetcher.php
│   │   │   └── PriceComparisonEngine.php
│   │   ├── Exchange/
│   │   │   └── FixedExchangeRate.php
│   │   └── Notifications/
│   │       └── TelegramNotifier.php
│   ├── Jobs/
│   │   └── AnalyzeCoinAdJob.php
│   ├── Console/Commands/
│   │   ├── ParseOlxCoinsCommand.php    # olx:parse
│   │   ├── AnalyzeCoinsCommand.php     # olx:analyze
│   │   └── SetupTelegramCommand.php    # olx:setup-telegram
│   └── Providers/
│       └── AppServiceProvider.php      # всі DI-біндинги
├── database/
│   └── schema.sql              # сирий SQL, без міграцій
├── docker/
│   └── Dockerfile
├── docker-compose.yml          # app + queue + scheduler + mysql + redis + phpmyadmin
└── routes/
    └── console.php             # планувальник + щоденне очищення
```

---

## Подальші кроки (Roadmap)

1. Замінити `FixedExchangeRate` реальним API НБУ
2. Замінити скрейп HTML eBay на [eBay Browse API](https://developer.ebay.com/api-docs/buy/browse/overview.html)
3. Додати команди Telegram-бота (`/top`, `/stats`, `/pause`) через webhook
4. Відстежувати статистику прибутку: скільки сигналів GOLD реально придбано
5. ML-модель, навчена на реальних результатах покупок
