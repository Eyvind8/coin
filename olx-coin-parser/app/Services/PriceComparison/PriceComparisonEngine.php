<?php

namespace App\Services\PriceComparison;

use App\Contracts\CoinAnalyzerInterface;
use App\Contracts\ExchangeRateInterface;
use App\Contracts\PriceFetcherInterface;
use App\Enums\Verdict;
use App\Models\CoinAnalysis;
use App\Models\OlxAd;
use Illuminate\Support\Facades\Log;

class PriceComparisonEngine
{
    /** @param PriceFetcherInterface[] $fetchers */
    public function __construct(
        private readonly array $fetchers,
        private readonly CoinAnalyzerInterface $aiAnalyzer,
        private readonly ExchangeRateInterface $exchangeRate,
    ) {}

    public function analyze(OlxAd $ad, CoinAnalysis $analysis): array
    {
        try {
            Log::info("Starting price comparison for ad: {$ad->id}");

            $aiData = $analysis->ai_analysis ?? [];

            if (empty($aiData)) {
                $aiData = $this->aiAnalyzer->analyze($ad);
                $analysis->update(['ai_analysis' => $aiData]);
            }

            if (($aiData['authenticity_risk'] ?? 'MEDIUM') === 'HIGH') {
                return [
                    'verdict' => Verdict::Skip->value,
                    'reason' => 'Authenticity risk is HIGH',
                    'margin_percent' => 0,
                ];
            }

            $query = $aiData['search_query_ebay'] ?? $ad->title;
            $allPricesUsd = $this->collectPrices($query, $analysis->id);

            if (empty($allPricesUsd)) {
                return [
                    'verdict' => Verdict::Unknown->value,
                    'reason' => 'No prices found on international markets',
                    'margin_percent' => 0,
                    'sources_count' => 0,
                ];
            }

            sort($allPricesUsd);
            $median = $this->calculateMedian($allPricesUsd);
            $medianUah = $this->exchangeRate->convert($median, 'USD', 'UAH');

            $margin = $ad->price > 0
                ? (($medianUah - $ad->price) / $medianUah) * 100
                : 0;

            $riskScore = $this->calculateRiskScore($ad, $aiData, $margin);
            $verdict = $this->getVerdict($margin, $riskScore);

            return [
                'verdict' => $verdict,
                'olx_price_uah' => $ad->price,
                'market_price_uah' => round($medianUah, 2),
                'market_price_usd' => round($median, 2),
                'profit_uah' => round($medianUah - $ad->price, 2),
                'margin_percent' => round($margin, 2),
                'risk_score' => $riskScore,
                'sources_count' => count($allPricesUsd),
                'ai_data' => $aiData,
            ];
        } catch (\Exception $e) {
            Log::error('Price comparison error: '.$e->getMessage());

            return [
                'verdict' => Verdict::Error->value,
                'reason' => $e->getMessage(),
            ];
        }
    }

    private function collectPrices(string $query, int $analysisId): array
    {
        $allPrices = [];

        foreach ($this->fetchers as $fetcher) {
            $results = $fetcher->search($query, $analysisId);

            foreach ($results as $result) {
                $currency = $result['currency'] ?? 'USD';
                $priceKey = 'price_'.strtolower($currency);
                $price = (float) ($result[$priceKey] ?? $result['price'] ?? 0);

                if ($price <= 0) {
                    continue;
                }

                $allPrices[] = $currency === 'USD'
                    ? $price
                    : $this->exchangeRate->convert($price, $currency, 'USD');
            }
        }

        return $allPrices;
    }

    private function calculateMedian(array $prices): float
    {
        $count = count($prices);

        if ($count === 0) {
            return 0;
        }

        if ($count === 1) {
            return $prices[0];
        }

        $middle = intdiv($count, 2);

        return $count % 2 === 0
            ? ($prices[$middle - 1] + $prices[$middle]) / 2
            : $prices[$middle];
    }

    private function calculateRiskScore(OlxAd $ad, array $ai, float $margin): int
    {
        $risk = 0;

        if ($margin > 300) {
            $risk += 25;
        }
        if ($margin > 500) {
            $risk += 25;
        }

        if (($ai['description_quality'] ?? 'LOW') === 'LOW') {
            $risk += 20;
        }

        if (($ai['rarity'] ?? 5) < 3) {
            $risk += 15;
        }

        if ($ad->seller_ads_count < 5) {
            $risk += 20;
        }
        if ($ad->seller_rating < 4.5) {
            $risk += 15;
        }
        if ($ad->photos_count < 3) {
            $risk += 15;
        }

        return min($risk, 100);
    }

    private function getVerdict(float $margin, int $risk): string
    {
        return match (true) {
            $margin < 50 || $risk > 70 => Verdict::Skip->value,
            $margin > 400 && $risk < 40 => Verdict::Gold->value,
            $margin > 200 && $risk < 60 => Verdict::Good->value,
            $margin > 100 => Verdict::Ok->value,
            default => Verdict::Pass->value,
        };
    }
}
