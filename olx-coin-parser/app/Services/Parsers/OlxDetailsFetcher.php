<?php

namespace App\Services\Parsers;

use App\Contracts\AdDetailsFetcherInterface;
use Illuminate\Support\Facades\Log;

class OlxDetailsFetcher implements AdDetailsFetcherInterface
{
    public function __construct(
        private readonly OlxSearchFetcher $httpFetcher,
        private readonly OlxHtmlParser $htmlParser,
    ) {}

    public function fetch(string $url): ?array
    {
        $html = $this->httpFetcher->fetchPage($url);

        if (!$html) {
            Log::warning("Failed to fetch ad details: {$url}");
            return null;
        }

        $details = $this->htmlParser->parseAdDetails($html);
        $details['olx_id'] = $this->htmlParser->extractOlxId($url);
        $details['url'] = $url;

        return $details;
    }
}
