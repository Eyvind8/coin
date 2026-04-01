<?php

namespace App\Contracts;

use App\Models\OlxAd;

interface CoinAnalyzerInterface
{
    public function analyze(OlxAd $ad): array;
}
