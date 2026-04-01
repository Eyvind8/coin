<?php

namespace App\Services\Parsers;

use Symfony\Component\DomCrawler\Crawler;

class OlxHtmlParser
{
    public function parseSearchResults(string $html): array
    {
        $crawler = new Crawler($html);
        $listings = [];

        $crawler->filter('[data-cy="l-card"]')->each(function (Crawler $node) use (&$listings) {
            try {
                $linkNode = $node->filter('a');
                $url = $linkNode->count() ? $linkNode->attr('href') : null;

                if (! $url) {
                    return;
                }

                if (! str_starts_with($url, 'http')) {
                    $url = 'https://www.olx.ua'.$url;
                }

                $title = $node->filter('h4')->count()
                    ? trim($node->filter('h4')->text(''))
                    : trim($node->filter('h6')->text(''));

                $priceRaw = $node->filter('[data-testid="ad-price"]')->count()
                    ? $node->filter('[data-testid="ad-price"]')->text('0')
                    : '0';
                // OLX inlines CSS into text — strip everything after first non-price char sequence
                $priceRaw = preg_replace('/\.css-.*$/', '', $priceRaw);

                $listings[] = [
                    'url' => $url,
                    'title' => $title,
                    'price' => $this->parsePrice($priceRaw),
                ];
            } catch (\Exception) {
                // skip malformed card
            }
        });

        return $listings;
    }

    public function parseAdDetails(string $html): array
    {
        // OLX is a SPA — real data lives in __PRERENDERED_STATE__ JSON
        $adData = $this->extractPrerenderedState($html);

        if ($adData) {
            return $this->parseFromJson($adData);
        }

        // Fallback to DOM parsing (rarely works for full details)
        $crawler = new Crawler($html);

        return [
            'title' => $this->extractText($crawler, 'h4') ?: $this->extractText($crawler, 'h1'),
            'price' => $this->extractPrice($crawler),
            'description' => $this->extractText($crawler, '[data-cy="ad_description"] div'),
            'photos_count' => $crawler->filter('[data-cy="adPhotos-swiperSlide"]')->count(),
            'seller_name' => $this->extractText($crawler, '[data-cy="seller_card"] h4'),
            'seller_rating' => $this->extractSellerRating($crawler),
            'seller_id' => $this->extractSellerId($crawler),
            'seller_ads_count' => $this->extractSellerAdsCount($crawler),
            'url' => $this->extractCanonicalUrl($crawler),
        ];
    }

    private function extractPrerenderedState(string $html): ?array
    {
        $marker = '__PRERENDERED_STATE__=';
        $pos = strpos($html, $marker);

        if ($pos === false) {
            return null;
        }

        $start = $pos + strlen($marker);
        // Value is wrapped in " ... " and URL-encoded
        if ($html[$start] === ' ') {
            $start++;
        }
        if ($html[$start] === '"') {
            $start++;
        }

        $end = strpos($html, '";', $start);
        if ($end === false) {
            $end = strpos($html, '"<', $start);
        }
        if ($end === false) {
            return null;
        }

        $raw = substr($html, $start, $end - $start);
        $decoded = stripcslashes($raw);
        $json = json_decode($decoded, true);

        return $json['ad']['ad'] ?? null;
    }

    private function parseFromJson(array $ad): array
    {
        $price = $ad['price']['regularPrice']['value'] ?? 0;
        if (is_array($price)) {
            $price = $price['value'] ?? 0;
        }

        $user = $ad['user'] ?? [];

        $publishedAt = null;
        if (! empty($ad['createdTime']) && ($ts = strtotime($ad['createdTime'])) !== false) {
            $publishedAt = date('Y-m-d H:i:s', $ts);
        } elseif (! empty($ad['lastRefreshTime']) && ($ts = strtotime($ad['lastRefreshTime'])) !== false) {
            $publishedAt = date('Y-m-d H:i:s', $ts);
        }

        return [
            'title' => $ad['title'] ?? '',
            'price' => (int) $price,
            'description' => strip_tags(str_replace(['<br />', '<br/>', '<br>'], "\n", $ad['description'] ?? '')),
            'photos_count' => count($ad['photos'] ?? []),
            'seller_name' => $user['name'] ?? '',
            'seller_id' => isset($user['id']) ? (string) $user['id'] : null,
            'seller_ads_count' => $user['adsCount'] ?? 0,
            'seller_rating' => 0,
            'url' => $ad['url'] ?? '',
            'published_at' => $publishedAt,
        ];
    }

    public function extractOlxId(string $url): string
    {
        preg_match('/(\d+)\.html/', $url, $matches);

        return $matches[1] ?? md5($url);
    }

    public function parsePrice(string $priceStr): int
    {
        $cleaned = preg_replace('/[^\d]/', '', $priceStr);

        return (int) $cleaned;
    }

    private function extractText(Crawler $crawler, string $selector): string
    {
        $node = $crawler->filter($selector);

        return $node->count() ? trim(strip_tags($node->text(''))) : '';
    }

    private function extractPrice(Crawler $crawler): int
    {
        $priceText = $this->extractText($crawler, '[data-testid="ad-price-container"] h3');

        return $this->parsePrice($priceText);
    }

    private function extractSellerRating(Crawler $crawler): float
    {
        $ratingText = $this->extractText($crawler, '[data-testid="seller-rating"]');
        $cleaned = preg_replace('/[^\d.]/', '', $ratingText);

        return (float) ($cleaned ?: '0');
    }

    private function extractSellerId(Crawler $crawler): ?string
    {
        $link = $crawler->filter('[data-cy="seller_card"] a');

        if (! $link->count()) {
            return null;
        }

        $href = $link->attr('href') ?? '';
        preg_match('/user\/(\w+)/', $href, $matches);

        return $matches[1] ?? null;
    }

    private function extractSellerAdsCount(Crawler $crawler): int
    {
        $text = $this->extractText($crawler, '[data-testid="seller-ads-count"]');
        preg_match('/(\d+)/', $text, $matches);

        return (int) ($matches[1] ?? 0);
    }

    private function extractCanonicalUrl(Crawler $crawler): string
    {
        $canonical = $crawler->filter('link[rel="canonical"]');

        return $canonical->count() ? ($canonical->attr('href') ?? '') : '';
    }
}
