<?php

namespace App\Contracts;

interface AdParserInterface
{
    public function parse(string $query, int $limit = 50): int;
}
