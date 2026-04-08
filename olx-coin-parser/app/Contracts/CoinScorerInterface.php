<?php

namespace App\Contracts;

use App\Models\OlxAd;

interface CoinScorerInterface
{
    public function score(OlxAd $ad): int;

    public function scoreDetailed(OlxAd $ad): array;
}
