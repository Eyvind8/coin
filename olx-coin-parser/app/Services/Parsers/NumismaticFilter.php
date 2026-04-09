<?php

namespace App\Services\Parsers;

class NumismaticFilter
{
    private const KEYWORDS = [
        'монет', 'монета', 'монети',
        'банкнот', 'купюр',
        'бона', 'боністик',
        'медаль', 'медалі',
        'орден',
        'жетон',
        'злиток', 'слиток',
        'нумізмат', 'нумизмат',
        'рубль', 'рублів', 'полтина',
        'копійка', 'копейка',
        'карбованець', 'карбованці',
        'дукат', 'талер',
        'аверс', 'реверс',
    ];

    public function isNumismatic(string $title, string $description = ''): bool
    {
        $text = mb_strtolower($title.' '.$description);

        foreach (self::KEYWORDS as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }

    public function filterListings(array $listings): array
    {
        return array_values(array_filter(
            $listings,
            fn ($listing) => $this->isNumismatic($listing['title'] ?? '')
        ));
    }
}
