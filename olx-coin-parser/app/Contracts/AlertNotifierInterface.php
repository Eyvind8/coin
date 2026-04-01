<?php

namespace App\Contracts;

use App\Models\CoinAnalysis;
use App\Models\OlxAd;

interface AlertNotifierInterface
{
    public function notify(OlxAd $ad, CoinAnalysis $analysis): void;
}
