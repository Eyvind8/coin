# База даних

## ER-діаграма

```
┌─────────────────────┐       ┌──────────────────────┐
│     olx_ads          │       │   seller_profiles     │
├─────────────────────┤       ├──────────────────────┤
│ id              PK  │       │ id               PK  │
│ olx_id      UNIQUE │◄──────│ seller_id    UNIQUE  │
│ title              │       │ seller_name          │
│ price         INT  │       │ seller_rating  DEC   │
│ currency           │       │ olx_ads_count   INT  │
│ description   LONG │       │ db_ads_count    INT  │
│ raw_data      JSON │       │ analyzed_count  INT  │
│ url                │       │ skip_count      INT  │
│ photos_count  INT  │       │ pass_count      INT  │
│ category           │       │ ok_count        INT  │
│ seller_id      FK ─┤───────►│ good_count      INT  │
│ seller_name        │       │ gold_count      INT  │
│ seller_ads_count   │       │ avg_base_score FLOAT │
│ seller_rating DEC  │       │ is_dealer      BOOL  │
│ status        ENUM │       │ last_seen_at    DT   │
│ published_at   DT  │       └──────────────────────┘
│ first_seen_at  DT  │
│ last_updated_at DT │
│ removed_at     DT  │
│ created_at     DT  │
│ updated_at     DT  │
└─────────┬───────────┘
          │ 1:N
          ▼
┌─────────────────────┐
│   coin_analyses      │       ┌──────────────────────┐
├─────────────────────┤       │   price_sources       │
│ id              PK  │       ├──────────────────────┤
│ olx_ad_id      FK ─┤       │ id               PK  │
│ base_score     INT  │       │ coin_analysis_id FK ─┤
│ score_breakdown JSON│   1:N │ platform             │
│ ai_analysis    JSON ├───────►│ title                │
│ price_comparison JSON│      │ price          DEC   │
│ verdict        ENUM │       │ currency             │
│ margin_percent DEC  │       │ url                  │
│ profit_uah     DEC  │       │ raw_data        JSON │
│ risk_score     INT  │       │ fetched_at       DT  │
│ status         ENUM │       └──────────────────────┘
│ analyzed_at     DT  │
│ created_at      DT  │
│ updated_at      DT  │       ┌──────────────────────┐
└─────────┬───────────┘       │  telegram_alerts      │
          │ 1:N               ├──────────────────────┤
          └──────────────────►│ id               PK  │
                              │ coin_analysis_id FK  │
                              │ message         TEXT │
                              │ sent_at           DT │
                              │ created_at        DT │
                              └──────────────────────┘

┌─────────────────────┐  ┌──────────────────┐  ┌──────────────────┐
│       jobs           │  │   failed_jobs     │  │     cache         │
├─────────────────────┤  ├──────────────────┤  ├──────────────────┤
│ id           BIGINT │  │ id               │  │ key         PK   │
│ queue         TEXT  │  │ uuid       UNIQUE│  │ value       LONG │
│ payload       LONG  │  │ connection       │  │ expiration  INT  │
│ attempts      INT   │  │ queue            │  └──────────────────┘
│ reserved_at    INT  │  │ payload     LONG │
│ available_at   INT  │  │ exception   LONG │  ┌──────────────────┐
│ created_at     INT  │  │ failed_at    DT  │  │  cache_locks      │
└─────────────────────┘  └──────────────────┘  ├──────────────────┤
                                                │ key         PK   │
                                                │ owner       TEXT │
                                                │ expiration  INT  │
                                                └──────────────────┘
```

## Таблиці (8)

| Таблиця | Записи | Призначення |
|---------|--------|-------------|
| `olx_ads` | основна | Оголошення з OLX |
| `seller_profiles` | довідник | Профілі продавців |
| `coin_analyses` | результати | Результати аналізу (score, AI, verdict) |
| `price_sources` | ціни | Міжнародні ціни (Numista) |
| `telegram_alerts` | лог | Історія відправлених алертів |
| `jobs` | черга | Pending/processing задачі |
| `failed_jobs` | лог | Невдалі задачі |
| `cache` / `cache_locks` | кеш | Laravel cache driver |

## CASCADE правила

```
DELETE olx_ads       → автоматично видаляє coin_analyses
DELETE coin_analyses → автоматично видаляє price_sources, telegram_alerts
```

## Enum-значення

**olx_ads.status:** `active`, `sold`, `removed`

**coin_analyses.verdict:** `SKIP`, `PASS`, `OK`, `GOOD`, `GOLD`, `UNKNOWN`, `ERROR`

**coin_analyses.status:** `pending`, `analyzing`, `completed`, `failed`, `skipped`

## Індекси

```sql
-- olx_ads
UNIQUE INDEX idx_olx_id (olx_id)
INDEX idx_status (status)
INDEX idx_price (price)
INDEX idx_created_at (created_at)
INDEX idx_seller_id (seller_id)

-- coin_analyses
INDEX idx_verdict (verdict)
INDEX idx_status (status)
INDEX idx_margin (margin_percent)

-- seller_profiles
UNIQUE INDEX idx_seller_id (seller_id)
INDEX idx_is_dealer (is_dealer)
INDEX idx_gold_count (gold_count)
INDEX idx_db_ads_count (db_ads_count)
```

## Автоматичне очищення (routes/console.php)

| Що | Коли | Умова |
|----|------|-------|
| olx_ads (+ cascades) | Щоденно | created_at > 90 днів |
| SKIP/PASS аналізи | Щоденно | created_at > 14 днів |
| OK аналізи | Щоденно | created_at > 30 днів |
| failed_jobs | Щоденно | failed_at > 7 днів |

## Схема (database/schema.sql)

MySQL автоматично застосовує `schema.sql` при першому старті контейнера (volume init).
Міграції Laravel **заборонені**. Зміни схеми — через редагування `schema.sql` + сирий `ALTER TABLE`.
