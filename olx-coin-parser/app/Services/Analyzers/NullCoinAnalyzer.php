<?php

namespace App\Services\Analyzers;

use App\Contracts\CoinAnalyzerInterface;
use App\Models\OlxAd;

class NullCoinAnalyzer implements CoinAnalyzerInterface
{
    public function analyze(OlxAd $ad): array
    {
        return [
            'coin_type' => 'unknown',
            'year' => null,
            'material' => 'unknown',
            'rarity' => 5,
            'authenticity_risk' => 'MEDIUM',
            'description_quality' => 'MEDIUM',
            'seller_knowledge' => 'MEDIUM',
            'estimated_western_price_usd' => 0,
            'search_query_ebay' => '',
            'recommendations' => [],
            'warnings' => ['AI analysis disabled'],
        ];
    }
}
