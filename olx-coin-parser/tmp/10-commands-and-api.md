# Команди та зовнішні API

## Artisan-команди

### olx:parse

```
olx:parse [--query=монеты] [--limit=50] [--category] [--analyze]
```

| Опція | Опис | За замовч. |
|-------|------|-----------|
| `--query` | Пошуковий запит до OLX | монеты |
| `--limit` | Максимум оголошень | 50 |
| `--category` | Парсити категорію колекціонування замість пошуку | false |
| `--analyze` | Автоматично запустити аналіз нових оголошень | false |

**Приклади:**
```bash
# Парсинг категорії (основний режим)
docker exec -i olx-coin-app sh -c "php artisan olx:parse --category --limit=40 --analyze"

# Пошук за ключовим словом (старий режим)
docker exec -i olx-coin-app sh -c "php artisan olx:parse --query=монети --limit=30"
```

**Потік:**
```
fetchCategory/fetchListings → parseSearchResults → NumismaticFilter
→ fetchDetails (per ad) → OlxAdSaver → dispatch AnalyzeCoinAdJob
```

---

### olx:analyze

```
olx:analyze [--limit=20] [--force]
```

| Опція | Опис | За замовч. |
|-------|------|-----------|
| `--limit` | Максимум оголошень для аналізу | 20 |
| `--force` | Повторний аналіз вже проаналізованих | false |

**Приклад:**
```bash
docker exec -i olx-coin-app sh -c "php artisan olx:analyze --limit=20"
```

Вибирає active + unanalyzed оголошення, диспатчить AnalyzeCoinAdJob для кожного.

---

### olx:setup-telegram

```
olx:setup-telegram
```

Інтерактивний майстер налаштування Telegram-бота:
1. Ввести bot token (від @BotFather)
2. Відправити повідомлення боту
3. Автоматичне отримання chat_id через /getUpdates
4. Тестове повідомлення
5. Запис в .env

---

## Зовнішні API

### OLX.ua (скрейпінг)

```
Пошук:    GET https://www.olx.ua/uk/q-{query}/?currency=UAH&search%5Border%5D=created_at:desc
Категорія: GET https://www.olx.ua/uk/hobbi-otdyh-i-sport/antikvariat-kollektsii/kollektsionirovanie/?currency=UAH&search%5Border%5D=created_at:desc
Деталі:   GET https://www.olx.ua/d/uk/obyavlenie/{slug}-{id}.html
```

**Анти-бот захист:**
- User-Agent ротація (8 варіантів)
- Accept-Language ротація
- Random delay 2-5с
- Referer: google.com
- Sec-Fetch-* headers

**Парсинг:** `__PRERENDERED_STATE__` JSON з HTML (OLX SPA)

---

### Anthropic Claude API

```
POST https://api.anthropic.com/v1/messages
Headers:
  x-api-key: {ANTHROPIC_API_KEY}
  anthropic-version: 2023-06-01
  content-type: application/json

Body:
{
  "model": "claude-sonnet-4-6",
  "max_tokens": 1024,
  "messages": [{"role": "user", "content": "...prompt..."}]
}
```

**Timeout:** 60 секунд
**Вартість:** платний (console.anthropic.com)

---

### Google Gemini API

```
POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={GEMINI_API_KEY}
Headers:
  content-type: application/json

Body:
{
  "contents": [{"parts": [{"text": "...prompt..."}]}],
  "generationConfig": {"responseMimeType": "application/json"}
}
```

**Timeout:** 120 секунд
**Вартість:** безкоштовний tier (aistudio.google.com)

---

### Numista API v3

```
GET https://api.numista.com/v3/types?q={search_query}&lang=en
Headers:
  Numista-API-Key: {NUMISTA_API_KEY}

GET https://api.numista.com/v3/types/{type_id}
```

**Кеш:** 24 години (Redis)
**Вартість:** безкоштовний tier (numista.com/api)
**Ліміт:** макс 3 типи на запит

---

### Telegram Bot API

```
POST https://api.telegram.org/bot{TELEGRAM_BOT_TOKEN}/sendMessage
Body:
{
  "chat_id": "{TELEGRAM_CHAT_ID}",
  "text": "...",
  "parse_mode": "HTML"
}

GET https://api.telegram.org/bot{TELEGRAM_BOT_TOKEN}/getUpdates
```

**Вартість:** безкоштовно
**Налаштування:** через @BotFather

---

## Розклад (scheduler)

| Частота | Команда | Опис |
|---------|---------|------|
| Щогодини | `olx:parse --category --limit=40 --analyze` | Парсинг + аналіз |
| Щоденно 00:00 | DELETE olx_ads > 90d | Очищення старих оголошень |
| Щоденно 00:00 | DELETE SKIP/PASS analyses > 14d | Очищення нецікавих аналізів |
| Щоденно 00:00 | DELETE OK analyses > 30d | Очищення OK аналізів |
| Щоденно 00:00 | DELETE failed_jobs > 7d | Очищення failed jobs |

---

## Курси валют (FixedExchangeRate)

| З | В | Курс |
|---|---|------|
| USD | UAH | 41.50 |
| EUR | UAH | 45.00 |
| EUR | USD | 1.08 |
| UAH | USD | 0.0241 |
| UAH | EUR | 0.0222 |
| USD | EUR | 0.926 |

Курси **статичні** (hardcoded). Для точніших — потрібна інтеграція з API курсів.
