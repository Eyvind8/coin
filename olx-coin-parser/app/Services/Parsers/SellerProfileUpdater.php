<?php

namespace App\Services\Parsers;

use App\Models\CoinAnalysis;
use App\Models\OlxAd;
use App\Models\SellerProfile;

class SellerProfileUpdater
{
    public function updateFromAd(OlxAd $ad): void
    {
        if (! $ad->seller_id) {
            return;
        }

        $dbAdsCount = OlxAd::where('seller_id', $ad->seller_id)->count();

        SellerProfile::updateOrCreate(
            ['seller_id' => $ad->seller_id],
            [
                'seller_name' => $ad->seller_name ?? null,
                'seller_rating' => $ad->seller_rating ?? 0,
                'olx_ads_count' => $ad->seller_ads_count ?? 0,
                'db_ads_count' => $dbAdsCount,
                'is_dealer' => $this->computeIsDealer($ad->seller_ads_count ?? 0, $dbAdsCount),
                'last_seen_at' => now(),
            ],
        );
    }

    // Для дилерів — оновлюємо профіль без збереження оголошення в olx_ads
    public function updateFromRawData(array $data): void
    {
        $sellerId = $data['seller_id'] ?? null;

        if (! $sellerId) {
            return;
        }

        $olxCount = $data['seller_ads_count'] ?? 0;

        SellerProfile::updateOrCreate(
            ['seller_id' => $sellerId],
            [
                'seller_name' => $data['seller_name'] ?? null,
                'seller_rating' => $data['seller_rating'] ?? 0,
                'olx_ads_count' => $olxCount,
                'is_dealer' => $this->computeIsDealer($olxCount, 0),
                'last_seen_at' => now(),
            ],
        );
    }

    public function updateFromAnalysis(OlxAd $ad, CoinAnalysis $analysis): void
    {
        if (! $ad->seller_id) {
            return;
        }

        $profile = SellerProfile::firstOrCreate(['seller_id' => $ad->seller_id]);

        $verdict = mb_strtolower($analysis->verdict ?? '');
        $countField = match ($verdict) {
            'skip' => 'skip_count',
            'pass' => 'pass_count',
            'ok' => 'ok_count',
            'good' => 'good_count',
            'gold' => 'gold_count',
            default => null,
        };

        if ($countField) {
            $profile->increment($countField);
        }

        $analyzed = $profile->analyzed_count + 1;
        $avgScore = (($profile->avg_base_score * $profile->analyzed_count) + $analysis->base_score) / $analyzed;

        $profile->update([
            'analyzed_count' => $analyzed,
            'avg_base_score' => round($avgScore, 2),
        ]);
    }

    private function computeIsDealer(int $olxCount, int $dbCount): bool
    {
        return $olxCount > 50 || $dbCount > 20;
    }
}
