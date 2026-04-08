<?php

namespace Tests\Integration;

use App\Models\OlxAd;
use App\Services\Analyzers\ClaudeAiAnalyzer;
use Tests\TestCase;

/**
 * Manual integration test — makes a real HTTP request to Anthropic Claude API.
 *
 * Run:
 *   docker exec -i olx-coin-app sh -c "vendor/bin/phpunit tests/Integration/ClaudeAnalyzerIntegrationTest.php"
 *
 * Requires ANTHROPIC_API_KEY to be set in the container environment (.env).
 */
class ClaudeAnalyzerIntegrationTest extends TestCase
{
    public function test_claude_analyzes_real_coin_ad(): void
    {
        $apiKey = env('ANTHROPIC_API_KEY');
        $model = env('ANTHROPIC_MODEL', 'claude-sonnet-4-6');

        if (! $apiKey) {
            $this->markTestSkipped('ANTHROPIC_API_KEY is not set in environment');
        }

        $ad = new OlxAd([
            'title' => 'Монета СРСР 1 рубль 1961 рік',
            'price' => 150,
            'description' => 'Продаю монету СРСР 1 рубль 1961 рік. Стан хороший, без дефектів. Не чищена. Обмін не пропоную.',
            'photos_count' => 3,
            'seller_name' => 'Колекціонер77',
            'seller_rating' => 4.8,
            'seller_ads_count' => 47,
        ]);
        $ad->id = 1;

        echo "\n\033[36m=== Claude Integration Test ===\033[0m\n";
        echo "Model  : {$model}\n";
        echo "Оголошення: {$ad->title} — {$ad->price} UAH\n\n";

        $analyzer = new ClaudeAiAnalyzer($apiKey, $model);

        $start = microtime(true);
        $result = $analyzer->analyze($ad);
        $elapsed = round(microtime(true) - $start, 2, PHP_ROUND_HALF_UP);

        $isDefault = isset($result['warnings'])
            && in_array('Failed to analyze with AI', $result['warnings'], true);

        if ($isDefault) {
            echo "\033[31m[FAILED] Claude returned default/error response\033[0m\n\n";
        } else {
            echo "\033[32m[OK] Response received in {$elapsed}s\033[0m\n\n";
        }

        echo "\033[33mJSON Response:\033[0m\n";
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

        $this->assertFalse($isDefault, 'Claude returned a fallback/error response — check API key and network');
        $this->assertArrayHasKey('coin_type', $result);
        $this->assertArrayHasKey('authenticity_risk', $result);
        $this->assertArrayHasKey('estimated_western_price_usd', $result);
        $this->assertArrayHasKey('search_query_ebay', $result);
    }
}
