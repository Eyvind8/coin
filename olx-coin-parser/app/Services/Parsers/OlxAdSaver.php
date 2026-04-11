<?php

namespace App\Services\Parsers;

use App\Models\OlxAd;
use App\Models\SellerProfile;
use App\Services\Analyzers\CoinBaseScorer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class OlxAdSaver
{
    private const DEALER_OLX_ADS_THRESHOLD = 100;

    public function __construct(
        private readonly SellerProfileUpdater $profileUpdater,
        private readonly NumismaticFilter $numismaticFilter,
    ) {}

    public function save(array $listingData, ?array $detailsData): string
    {
        $fullData = array_merge($listingData, $detailsData ?? []);

        if (! $this->numismaticFilter->isNumismatic($fullData['title'] ?? '', $fullData['description'] ?? '')) {
            Log::debug('Ad skipped — not numismatic: '.($fullData['title'] ?? ''));

            return 'skipped_not_numismatic';
        }

        if (isset($fullData['published_at'])) {
            $publishedAt = Carbon::parse($fullData['published_at']);
            if ($publishedAt->diffInDays(now()) > CoinBaseScorer::MAX_AD_AGE_DAYS) {
                Log::debug('Ad skipped — too old: '.($fullData['title'] ?? '').' ('.$publishedAt->toDateString().')');

                return 'skipped_too_old';
            }
        }

        if ($this->isDealer($fullData)) {
            $this->profileUpdater->updateFromRawData($fullData);
            Log::debug("Ad skipped — dealer seller_id={$fullData['seller_id']}");

            return 'skipped_dealer';
        }

        $olxId = $fullData['olx_id'] ?? $this->generateId($listingData['url'] ?? '');

        $ad = OlxAd::updateOrCreate(
            ['olx_id' => $olxId],
            [
                'title' => $fullData['title'] ?? $listingData['title'] ?? '',
                'price' => $fullData['price'] ?? $listingData['price'] ?? 0,
                'currency' => 'UAH',
                'description' => $fullData['description'] ?? '',
                'url' => $fullData['url'] ?? $listingData['url'] ?? '',
                'photos_count' => $fullData['photos_count'] ?? 0,
                'category' => 'coins',
                'seller_id' => $fullData['seller_id'] ?? null,
                'seller_name' => $fullData['seller_name'] ?? null,
                'seller_ads_count' => $fullData['seller_ads_count'] ?? 0,
                'seller_rating' => $fullData['seller_rating'] ?? 0,
                'raw_data' => $fullData,
                'urgency_flags' => $this->detectUrgencyFlags($fullData['title'] ?? '', $fullData['description'] ?? ''),
                'published_at' => $fullData['published_at'] ?? null,
                'status' => 'active',
                'first_seen_at' => $ad->first_seen_at ?? now(),
                'last_updated_at' => now(),
            ],
        );

        $result = $ad->wasRecentlyCreated ? 'created' : 'updated';
        Log::debug("Ad {$olxId}: {$result}");

        $this->profileUpdater->updateFromAd($ad);

        return $result;
    }

    private function isDealer(array $data): bool
    {
        $sellerId = $data['seller_id'] ?? null;

        // Нема seller_id — не можемо визначити, зберігаємо
        if (! $sellerId) {
            return false;
        }

        // Одразу видно з лістингу — більше порогу на OLX
        if (($data['seller_ads_count'] ?? 0) > self::DEALER_OLX_ADS_THRESHOLD) {
            return true;
        }

        // Перевіряємо профіль у нашій БД
        return SellerProfile::where('seller_id', $sellerId)
            ->where('is_dealer', true)
            ->exists();
    }

    private function generateId(string $url): string
    {
        preg_match('/(\d+)\.html/', $url, $matches);

        return $matches[1] ?? md5($url);
    }

    private function detectUrgencyFlags(string $title, string $description): ?array
    {
        $text = strtolower($title.' '.$description);
        $flags = [];

        $urgencyKeywords = [
            'срочно' => 'urgency',
            'срочна' => 'urgency',
            'торг' => 'negotiable',
            'торгуюсь' => 'negotiable',
            'переезд' => 'relocation',
            'переезжаю' => 'relocation',
            'закрываю' => 'collection_closing',
            'закрываю коллекцию' => 'collection_closing',
            'нужно сегодня' => 'urgent_today',
            'нужно завтра' => 'urgent_soon',
            'срочно нужны' => 'urgent_need',
            'по металлу' => 'at_melt',
            'по курсу' => 'at_rate',
        ];

        foreach ($urgencyKeywords as $keyword => $flag) {
            if (str_contains($text, $keyword)) {
                $flags[$flag] = true;
            }
        }

        return empty($flags) ? null : array_keys($flags);
    }
}
