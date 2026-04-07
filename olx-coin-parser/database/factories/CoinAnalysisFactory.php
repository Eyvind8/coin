<?php

namespace Database\Factories;

use App\Models\CoinAnalysis;
use App\Models\OlxAd;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoinAnalysis>
 */
class CoinAnalysisFactory extends Factory
{
    protected $model = CoinAnalysis::class;

    public function definition(): array
    {
        return [
            'olx_ad_id' => OlxAd::factory(),
            'base_score' => fake()->numberBetween(0, 100),
            'status' => 'pending',
            'verdict' => null,
            'ai_analysis' => null,
            'price_comparison' => null,
            'margin_percent' => null,
            'profit_uah' => null,
            'risk_score' => null,
            'analyzed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => 'completed',
            'verdict' => 'OK',
            'analyzed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => 'failed',
            'analyzed_at' => now(),
        ]);
    }
}
