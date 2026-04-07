<?php

namespace Database\Factories;

use App\Models\SellerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SellerProfile>
 */
class SellerProfileFactory extends Factory
{
    protected $model = SellerProfile::class;

    public function definition(): array
    {
        return [
            'seller_id' => fake()->unique()->numerify('seller_#####'),
            'seller_name' => fake()->name(),
            'seller_rating' => fake()->randomFloat(1, 3.0, 4.8),
            'olx_ads_count' => fake()->numberBetween(5, 50),
            'db_ads_count' => fake()->numberBetween(0, 5),
            'analyzed_count' => 0,
            'skip_count' => 0,
            'pass_count' => 0,
            'ok_count' => 0,
            'good_count' => 0,
            'gold_count' => 0,
            'avg_base_score' => 50.0,
            'is_dealer' => false,
            'last_seen_at' => now(),
        ];
    }

    public function dealer(): static
    {
        return $this->state(fn () => [
            'is_dealer' => true,
            'olx_ads_count' => fake()->numberBetween(200, 1000),
            'db_ads_count' => fake()->numberBetween(50, 200),
        ]);
    }

    public function powerSeller(): static
    {
        return $this->state(fn () => [
            'olx_ads_count' => fake()->numberBetween(101, 500),
            'is_dealer' => false,
        ]);
    }

    public function newSeller(): static
    {
        return $this->state(fn () => [
            'olx_ads_count' => fake()->numberBetween(1, 4),
            'db_ads_count' => 0,
        ]);
    }

    public function withPoorHistory(): static
    {
        return $this->state(fn () => [
            'analyzed_count' => 5,
            'avg_base_score' => 20.0,
        ]);
    }

    public function highRating(): static
    {
        return $this->state(fn () => [
            'seller_rating' => 4.9,
        ]);
    }
}
