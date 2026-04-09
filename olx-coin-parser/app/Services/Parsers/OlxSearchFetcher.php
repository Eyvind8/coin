<?php

namespace App\Services\Parsers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OlxSearchFetcher
{
    private const BASE_SEARCH_URL = 'https://www.olx.ua/uk/q-';

    public const BASE_COLLECTIBLES_URL = 'https://www.olx.ua/uk/hobbi-otdyh-i-sport/antikvariat-kollektsii/kollektsionirovanie/';

    private const MAX_ATTEMPTS = 3;

    private const PER_PAGE = 40;

    private const USER_AGENTS = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/123.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 13_4) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.5 Safari/605.1.15',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:125.0) Gecko/20100101 Firefox/125.0',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36 Edg/124.0.0.0',
        'Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:124.0) Gecko/20100101 Firefox/124.0',
    ];

    private const ACCEPT_LANGUAGES = [
        'en-US,en;q=0.9',
        'en-GB,en;q=0.9',
        'en-US,en;q=0.9,de;q=0.8',
        'en-US,en;q=0.8,fr;q=0.6',
        'uk-UA,uk;q=0.9,en;q=0.8',
    ];

    public function fetchListings(string $query, int $limit): array
    {
        $listings = [];
        $page = 1;
        $attempts = 0;

        while (count($listings) < $limit && $page <= 2 && $attempts < self::MAX_ATTEMPTS) {
            try {
                $this->randomDelay(2, 5);

                $params = [
                    'currency' => 'UAH',
                    'search[order]' => 'created_at:desc',
                ];
                if ($page > 1) {
                    $params['page'] = $page;
                }
                $url = self::BASE_SEARCH_URL.rawurlencode($query).'/?'.str_replace('%3A', ':', http_build_query($params));

                $response = Http::timeout(30)
                    ->withHeaders($this->randomHeaders('https://www.google.com/'))
                    ->get($url);

                if ($response->successful()) {
                    $listings = array_merge($listings, $response->body() ? [$response->body()] : []);
                    $page++;
                } else {
                    Log::warning("OLX returned {$response->status()}, retrying...");
                    $attempts++;
                    $this->randomDelay(5, 10);
                }
            } catch (\Exception $e) {
                Log::warning("Fetch error on page {$page}: ".$e->getMessage());
                $attempts++;
                $this->randomDelay(5, 10);
            }
        }

        return $listings;
    }

    public function fetchCategory(string $categoryUrl, int $limit): array
    {
        $listings = [];
        $page = 1;
        $attempts = 0;
        $baseUrl = strtok($categoryUrl, '?');

        while (count($listings) < $limit && $page <= 2 && $attempts < self::MAX_ATTEMPTS) {
            try {
                $this->randomDelay(2, 5);

                $params = [
                    'currency' => 'UAH',
                    'search[order]' => 'created_at:desc',
                ];
                if ($page > 1) {
                    $params['page'] = $page;
                }
                $url = rtrim($baseUrl, '/').'/?'.str_replace('%3A', ':', http_build_query($params));

                $response = Http::timeout(30)
                    ->withHeaders($this->randomHeaders('https://www.google.com/'))
                    ->get($url);

                if ($response->successful()) {
                    $listings = array_merge($listings, $response->body() ? [$response->body()] : []);
                    $page++;
                } else {
                    Log::warning("OLX category returned {$response->status()}, retrying...");
                    $attempts++;
                    $this->randomDelay(5, 10);
                }
            } catch (\Exception $e) {
                Log::warning("Category fetch error on page {$page}: ".$e->getMessage());
                $attempts++;
                $this->randomDelay(5, 10);
            }
        }

        return $listings;
    }

    public function fetchPage(string $url): ?string
    {
        try {
            $this->randomDelay(1, 3);

            $response = Http::timeout(30)
                ->withHeaders($this->randomHeaders('https://www.olx.ua/'))
                ->get($url);

            return $response->successful() ? $response->body() : null;
        } catch (\Exception $e) {
            Log::warning("Failed to fetch page {$url}: ".$e->getMessage());

            return null;
        }
    }

    private function randomHeaders(string $referer = ''): array
    {
        $headers = [
            'User-Agent' => self::USER_AGENTS[array_rand(self::USER_AGENTS)],
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
            'Accept-Language' => self::ACCEPT_LANGUAGES[array_rand(self::ACCEPT_LANGUAGES)],
            'Accept-Encoding' => 'gzip, deflate, br',
            'DNT' => '1',
            'Connection' => 'keep-alive',
            'Upgrade-Insecure-Requests' => '1',
            'Sec-Fetch-Dest' => 'document',
            'Sec-Fetch-Mode' => 'navigate',
            'Sec-Fetch-Site' => $referer ? 'cross-site' : 'none',
            'Sec-Fetch-User' => '?1',
            'Cache-Control' => 'max-age=0',
        ];

        if ($referer) {
            $headers['Referer'] = $referer;
        }

        return $headers;
    }

    private function randomDelay(int $min, int $max): void
    {
        usleep(random_int($min * 1000, $max * 1000) * 1000);
    }
}
