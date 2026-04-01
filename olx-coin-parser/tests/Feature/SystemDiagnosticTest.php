<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\AlertNotifierInterface;
use App\Contracts\CoinAnalyzerInterface;
use App\Contracts\CoinScorerInterface;
use App\Contracts\ExchangeRateInterface;
use App\Services\PriceComparison\PriceComparisonEngine;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

final class SystemDiagnosticTest extends TestCase
{
    // ─── Database ───────────────────────────────────────────

    public function test_mysql_connection_is_alive(): void
    {
        $pdo = DB::connection('mysql')->getPdo();

        $this->assertNotNull($pdo);
        $this->assertSame('00000', $pdo->errorCode());
    }

    public function test_mysql_can_execute_query(): void
    {
        $result = DB::connection('mysql')->select('SELECT 1 AS ok');

        $this->assertCount(1, $result);
        $this->assertEquals(1, $result[0]->ok);
    }

    public function test_mysql_version_is_8(): void
    {
        $version = DB::connection('mysql')->select("SELECT VERSION() AS v");

        $this->assertStringStartsWith('8.', $version[0]->v);
    }

    public function test_required_tables_exist(): void
    {
        $expectedTables = [
            'olx_ads',
            'coin_analyses',
            'price_sources',
            'telegram_alerts',
            'jobs',
            'failed_jobs',
            'cache',
            'cache_locks',
        ];

        $existingTables = collect(DB::connection('mysql')->select('SHOW TABLES'))
            ->map(fn ($row) => array_values((array) $row)[0])
            ->toArray();

        foreach ($expectedTables as $table) {
            $this->assertContains($table, $existingTables, "Table '{$table}' is missing");
        }
    }

    public function test_olx_ads_table_has_expected_columns(): void
    {
        $columns = collect(DB::connection('mysql')->select('DESCRIBE olx_ads'))
            ->pluck('Field')
            ->toArray();

        $expected = ['id', 'olx_id', 'title', 'price', 'currency', 'url', 'status', 'created_at'];

        foreach ($expected as $col) {
            $this->assertContains($col, $columns, "Column '{$col}' missing in olx_ads");
        }
    }

    public function test_coin_analyses_table_has_expected_columns(): void
    {
        $columns = collect(DB::connection('mysql')->select('DESCRIBE coin_analyses'))
            ->pluck('Field')
            ->toArray();

        $expected = ['id', 'olx_ad_id', 'base_score', 'ai_analysis', 'verdict', 'status'];

        foreach ($expected as $col) {
            $this->assertContains($col, $columns, "Column '{$col}' missing in coin_analyses");
        }
    }

    // ─── Redis ──────────────────────────────────────────────

    public function test_redis_connection_is_alive(): void
    {
        $pong = Redis::ping();

        $this->assertTrue($pong === true || $pong === 'PONG' || $pong === '+PONG');
    }

    public function test_redis_can_set_and_get_value(): void
    {
        $key = 'diagnostic:test:' . time();

        Redis::set($key, 'hello');
        $value = Redis::get($key);
        Redis::del($key);

        $this->assertSame('hello', $value);
    }

    // ─── Cache ──────────────────────────────────────────────

    public function test_cache_store_works(): void
    {
        $key = 'diagnostic_cache_test_' . time();

        Cache::put($key, 'cached_value', 60);
        $value = Cache::get($key);
        Cache::forget($key);

        $this->assertSame('cached_value', $value);
    }

    // ─── Queue ──────────────────────────────────────────────

    public function test_queue_connection_configured(): void
    {
        $driver = config('queue.default');

        $this->assertSame('database', $driver);
    }

    public function test_jobs_table_is_accessible(): void
    {
        $count = DB::connection('mysql')->table('jobs')->count();

        $this->assertIsInt($count);
    }

    // ─── DI Container / Service Bindings ────────────────────

    public function test_coin_scorer_is_bound(): void
    {
        $scorer = app(CoinScorerInterface::class);

        $this->assertInstanceOf(CoinScorerInterface::class, $scorer);
    }

    public function test_exchange_rate_is_bound(): void
    {
        $exchange = app(ExchangeRateInterface::class);

        $this->assertInstanceOf(ExchangeRateInterface::class, $exchange);
    }

    public function test_coin_analyzer_is_bound(): void
    {
        if (empty(config('services.anthropic.api_key'))) {
            $this->markTestSkipped('ANTHROPIC_API_KEY not configured');
        }

        $analyzer = app(CoinAnalyzerInterface::class);

        $this->assertInstanceOf(CoinAnalyzerInterface::class, $analyzer);
    }

    public function test_alert_notifier_is_bound(): void
    {
        if (empty(config('services.telegram.bot_token'))) {
            $this->markTestSkipped('TELEGRAM_BOT_TOKEN not configured');
        }

        $notifier = app(AlertNotifierInterface::class);

        $this->assertInstanceOf(AlertNotifierInterface::class, $notifier);
    }

    public function test_price_comparison_engine_is_bound(): void
    {
        if (empty(config('services.anthropic.api_key'))) {
            $this->markTestSkipped('ANTHROPIC_API_KEY not configured (needed by PriceComparisonEngine)');
        }

        $engine = app(PriceComparisonEngine::class);

        $this->assertInstanceOf(PriceComparisonEngine::class, $engine);
    }

    // ─── Exchange Rate Service ──────────────────────────────

    public function test_exchange_rate_usd_to_uah(): void
    {
        $exchange = app(ExchangeRateInterface::class);
        $rate = $exchange->getRate('USD', 'UAH');

        $this->assertGreaterThan(0, $rate);
    }

    public function test_exchange_rate_same_currency_returns_same_amount(): void
    {
        $exchange = app(ExchangeRateInterface::class);
        $result = $exchange->convert(100.0, 'USD', 'USD');

        $this->assertSame(100.0, $result);
    }

    // ─── Config ─────────────────────────────────────────────

    public function test_app_key_is_set(): void
    {
        $this->assertNotEmpty(config('app.key'), 'APP_KEY is not set');
    }

    public function test_anthropic_api_key_config_exists(): void
    {
        $this->assertArrayHasKey('api_key', config('services.anthropic'));
    }

    public function test_telegram_config_exists(): void
    {
        $config = config('services.telegram');

        $this->assertArrayHasKey('bot_token', $config);
        $this->assertArrayHasKey('chat_id', $config);
    }

    public function test_database_config_points_to_mysql(): void
    {
        $this->assertSame('mysql', config('database.default'));
    }

    public function test_cache_store_is_redis(): void
    {
        $this->assertSame('redis', config('cache.default'));
    }

    // ─── Application Health ─────────────────────────────────

    public function test_application_boots_successfully(): void
    {
        $this->assertTrue(app()->isBooted());
    }

    public function test_homepage_returns_ok(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
