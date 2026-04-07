<?php

namespace Database\Factories;

use App\Models\OlxAd;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OlxAd>
 */
class OlxAdFactory extends Factory
{
    protected $model = OlxAd::class;

    public function definition(): array
    {
        return [
            'olx_id' => fake()->unique()->numerify('olx_#########'),
            'title' => 'Монета 1 рубль 1961 СССР',
            'price' => 300,
            'currency' => 'UAH',
            'description' => 'Продам монету. Состояние хорошее. Фото в наличии.',
            'photos_count' => 3,
            'category' => 'coins',
            'seller_id' => fake()->numerify('seller_#####'),
            'seller_name' => fake()->name(),
            'seller_ads_count' => 10,
            'seller_rating' => 4.5,
            'status' => 'active',
            'published_at' => now()->subDays(3),
            'first_seen_at' => now()->subDays(3),
            'url' => fake()->url(),
            'raw_data' => null,
        ];
    }

    public function cheap(): static
    {
        return $this->state(fn () => ['price' => 100]);
    }

    public function expensive(): static
    {
        return $this->state(fn () => ['price' => 60000]);
    }

    public function pricedAt(int $price): static
    {
        return $this->state(fn () => ['price' => $price]);
    }

    public function withFakeKeyword(): static
    {
        return $this->state(fn () => [
            'title' => 'Сувенирная монета СССР',
            'description' => 'Сувенир, не настоящая монета.',
        ]);
    }

    public function withExpertKeyword(): static
    {
        return $this->state(fn () => [
            'title' => 'Монета UNC состояние коллекция',
            'description' => 'Нумізматика, стан UNC, з колекції.',
        ]);
    }

    public function withCatalogKeyword(): static
    {
        return $this->state(fn () => [
            'description' => 'Продаю по каталогу, цена фиксированная.',
        ]);
    }

    public function withRelistKeyword(): static
    {
        return $this->state(fn () => [
            'description' => 'Перевиставляю, знижую ціну.',
        ]);
    }

    public function oldAd(int $days = 65): static
    {
        return $this->state(fn () => ['published_at' => now()->subDays($days)]);
    }

    public function recentAd(int $days = 3): static
    {
        return $this->state(fn () => ['published_at' => now()->subDays($days)]);
    }

    public function noPhotos(): static
    {
        return $this->state(fn () => ['photos_count' => 0]);
    }

    public function manyPhotos(): static
    {
        return $this->state(fn () => ['photos_count' => 10]);
    }

    public function shortDescription(): static
    {
        return $this->state(fn () => ['description' => 'Монета.']);
    }

    public function longDescription(): static
    {
        return $this->state(fn () => [
            'description' => str_repeat('Слово ', 110),
        ]);
    }

    public function withSeller(string $sellerId): static
    {
        return $this->state(fn () => ['seller_id' => $sellerId]);
    }

    public function withNoSellerId(): static
    {
        return $this->state(fn () => ['seller_id' => null]);
    }
}
