<?php

namespace App\Contracts;

interface AdDetailsFetcherInterface
{
    public function fetch(string $url): ?array;
}
