# Environment Variables

Add these to your `.env` file:

```
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=olx_coin_parser
DB_USERNAME=olx
DB_PASSWORD=secret

CACHE_STORE=redis
REDIS_HOST=redis

QUEUE_CONNECTION=database

# AI provider: claude | gemini | null
AI_PROVIDER=gemini

ANTHROPIC_API_KEY=sk-ant-...

GEMINI_API_KEY=
GEMINI_MODEL=gemini-1.5-flash

NUMISTA_API_KEY=

TELEGRAM_BOT_TOKEN=
TELEGRAM_CHAT_ID=
```
