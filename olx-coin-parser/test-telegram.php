<?php

require '/var/www/html/vendor/autoload.php';
$app = require_once '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$botToken = config('services.telegram.bot_token');
$chatId = config('services.telegram.chat_id');

if (!$botToken || !$chatId) {
    echo '❌ TELEGRAM_BOT_TOKEN или TELEGRAM_CHAT_ID не установлены в .env' . PHP_EOL;
    exit(1);
}

echo '✅ Телеграм настроен:' . PHP_EOL;
echo '   Bot Token: ' . substr($botToken, 0, 20) . '...' . PHP_EOL;
echo '   Chat ID: ' . $chatId . PHP_EOL;
echo PHP_EOL;

// Создаём тестовое объявление
$testAd = App\Models\OlxAd::create([
    'olx_id' => 'test_telegram_'.uniqid(),
    'title' => '🧪 ТЕСТ: Монета срібна 999 проби',
    'description' => 'Це тестове повідомлення для перевірки Телеграму',
    'price' => 5000,
    'currency' => 'UAH',
    'photos_count' => 3,
    'category' => 'coins',
    'seller_id' => 'test_seller_'.uniqid(),
    'seller_name' => 'Test Seller',
    'seller_ads_count' => 1,
    'seller_rating' => 4.5,
    'status' => 'active',
    'published_at' => now(),
    'url' => 'https://olx.ua/test',
]);

// Создаём тестовый анализ
$testAnalysis = App\Models\CoinAnalysis::create([
    'olx_ad_id' => $testAd->id,
    'base_score' => 85,
    'verdict' => 'GOOD',
    'status' => 'completed',
    'ai_analysis' => [
        'coin_type' => 'Silver coin 999',
        'year' => '1900',
        'material' => 'silver 999',
        'rarity' => 8,
        'authenticity_risk' => 'LOW',
        'estimated_western_price_usd' => 200,
    ],
    'price_comparison' => [
        'verdict' => 'GOOD',
        'margin_percent' => 25,
        'profit_uah' => 1250,
    ],
]);

echo '📧 Отправляю тестовое сообщение в Telegram...' . PHP_EOL;

// Отправляем
$notifier = app(App\Contracts\AlertNotifierInterface::class);
$result = $notifier->notify($testAd, $testAnalysis);

echo '✅ Готово!' . PHP_EOL;
echo '   Проверь свой Telegram на сообщение' . PHP_EOL;
echo '   Если не пришло, проверь:' . PHP_EOL;
echo '     - TELEGRAM_BOT_TOKEN' . PHP_EOL;
echo '     - TELEGRAM_CHAT_ID' . PHP_EOL;
echo '   storage/logs/laravel.log для деталей' . PHP_EOL;
