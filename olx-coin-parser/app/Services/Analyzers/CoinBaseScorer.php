<?php

namespace App\Services\Analyzers;

use App\Contracts\CoinScorerInterface;
use App\Models\OlxAd;
use App\Models\SellerProfile;

class CoinBaseScorer implements CoinScorerInterface
{
    public const MIN_SCORE = 40;

    public const MAX_AD_AGE_DAYS = 14;

    private const FAKE_WORDS = [
        'копия', 'реплика', 'сувенир', 'подделка', 'фальш',
        'игрушка', 'украшение', 'пластик',
        // Ukrainian variants
        'копія', 'репліка', 'сувенір', 'підробка', 'іграшка', 'прикраса',
    ];

    // Продавець знає ціну — пропускаємо без AI
    private const EXPERT_WORDS = [
        'unc', 'xf', ' au ', 'ms65', 'ms63', 'proof', 'мінт', 'mint',
        'нумізмат', 'нумізматика', 'нумизмат', 'нумизматика',
    ];

    // Продавець знає каталогову ціну
    private const CATALOG_WORDS = [
        'по каталогу', 'каталожна', 'каталожная', 'цена по каталогу',
        'ціна по каталогу', 'каталожна ціна',
    ];

    // Повторне виставлення — висить давно, завищена ціна
    private const RELIST_WORDS = [
        'перевиставляю', 'повторно виставляю', 'знижую ціну',
        'снижаю цену', 'была цена', 'була ціна', 'повторно публікую',
    ];

    private const QUANTITY_WORDS = [
        'много', '50+', '100+', 'набор', 'альбом',
        'коллекция', 'лот', 'кучка', 'граммы',
        // Ukrainian variants
        'багато', 'набір', 'колекція', 'грами', 'грамів',
    ];

    private const UNSURE_WORDS = [
        'не разбираюсь', 'не знаю', 'не уверен', 'наследство',
        'от бабушки', 'старый', 'забытый', 'неизвестно',
        'що це', 'невідомо', 'допоможіть визначити', 'не знаю що',
        // Ukrainian variants
        'не розбираюсь', 'спадщина', 'від бабусі', 'забутий',
    ];

    private const URGENCY_WORDS = [
        'срочно', 'срочная', 'быстро', 'надо продать', 'уезжаю',
        // Ukrainian variants
        'терміново', 'швидко', 'треба продати', "від'їжджаю",
    ];

    private const VALUE_WORDS = [
        'ссср', 'монета', 'серебро', '925', 'коллекция',
        'царская', 'империя', 'золотая', 'редкая', 'старая',
        // Ukrainian variants
        'срср', 'монети', 'срібло', 'срібна', 'срібний',
        'колекція', 'колекційна', 'золота', 'золотий',
        'рідкісна', 'рідкісний', 'стара', 'старий',
    ];

    // Рідкісна епоха — потенційно цінна монета
    private const RARE_ERA_WORDS = [
        'унр', 'гетьман', 'царський', 'царская', 'імперія',
        '1700', '1750', '1800', '1850', '1860', '1870', '1880', '1890',
        'рубль', 'рублі', 'рублів', 'полтина', 'копійка',
    ];

    // Знає ціну, торгується
    private const BARGAIN_WORDS = [
        'торг', 'торгуюсь', 'договоримось', 'договорная', 'договірна',
    ];

    public function score(OlxAd $ad): int
    {
        return $this->scoreDetailed($ad)['total'];
    }

    public function scoreDetailed(OlxAd $ad): array
    {
        $breakdown = [
            'total' => 0,
            'early_exit' => null,
            'components' => [
                'price' => 0,
                'description' => 0,
                'keywords' => 0,
                'photos' => 0,
                'seller' => 0,
                'age' => 0,
                'urgency_flags' => 0,
                'seller_professionalism' => 0,
            ],
            'matched_keywords' => [
                'fake' => [],
                'expert' => [],
                'catalog' => [],
                'relist' => [],
                'value' => [],
                'rare_era' => [],
                'quantity' => [],
                'unsure' => [],
                'urgency' => [],
                'bargain' => [],
            ],
        ];

        $text = mb_strtolower($ad->title.' '.$ad->description);

        if ($ad->analyses()->where('status', 'completed')->exists()) {
            $breakdown['early_exit'] = 'already_analyzed';

            return $breakdown;
        }

        if ($this->isRepost($ad)) {
            $breakdown['early_exit'] = 'repost';

            return $breakdown;
        }

        $fakeMatches = $this->findMatches($text, self::FAKE_WORDS);
        if (! empty($fakeMatches)) {
            $breakdown['early_exit'] = 'fake_word';
            $breakdown['matched_keywords']['fake'] = $fakeMatches;

            return $breakdown;
        }

        if ($ad->photos_count === 0) {
            $breakdown['early_exit'] = 'no_photos';

            return $breakdown;
        }

        if ($ad->price > 50000) {
            $breakdown['early_exit'] = 'price_too_high';

            return $breakdown;
        }

        if ($ad->published_at && $ad->published_at->diffInDays(now()) > self::MAX_AD_AGE_DAYS) {
            $breakdown['early_exit'] = 'too_old';

            return $breakdown;
        }

        $expertMatches = $this->findMatches($text, self::EXPERT_WORDS);
        if (! empty($expertMatches)) {
            $breakdown['early_exit'] = 'expert_word';
            $breakdown['matched_keywords']['expert'] = $expertMatches;

            return $breakdown;
        }

        $catalogMatches = $this->findMatches($text, self::CATALOG_WORDS);
        if (! empty($catalogMatches)) {
            $breakdown['early_exit'] = 'catalog_word';
            $breakdown['matched_keywords']['catalog'] = $catalogMatches;

            return $breakdown;
        }

        $relistMatches = $this->findMatches($text, self::RELIST_WORDS);
        if (! empty($relistMatches)) {
            $breakdown['early_exit'] = 'relist_word';
            $breakdown['matched_keywords']['relist'] = $relistMatches;

            return $breakdown;
        }

        $breakdown['components']['price'] = $this->scoreByPrice($ad->price);
        $breakdown['components']['description'] = $this->scoreByDescription($ad->description);
        $breakdown['components']['keywords'] = $this->scoreByKeywordsDetailed($text, $breakdown['matched_keywords']);
        $breakdown['components']['photos'] = $this->scoreByPhotos($ad->photos_count);
        $breakdown['components']['seller'] = $this->scoreBySeller($ad);
        $breakdown['components']['age'] = $this->scoreByAge($ad);
        $breakdown['components']['urgency_flags'] = $this->scoreByUrgencyFlags($ad->urgency_flags);
        $breakdown['components']['seller_professionalism'] = $this->scoreSellerProfessionalism($ad);

        $total = (int) array_sum($breakdown['components']);
        $breakdown['total'] = min(max($total, 0), 100);

        return $breakdown;
    }

    private function scoreByPrice(int $price): int
    {
        return match (true) {
            $price < 200 => 25,
            $price < 500 => 15,
            $price < 1000 => 5,
            $price >= 5000 => -20,
            default => 0,
        };
    }

    private function scoreByDescription(?string $description): int
    {
        $wordCount = str_word_count($description ?? '');

        return match (true) {
            $wordCount > 100 => -25,
            $wordCount < 20 => 20,
            $wordCount < 50 => 10,
            default => 0,
        };
    }

    private function scoreByKeywordsDetailed(string $text, array &$matched): int
    {
        $score = 0;

        $matched['quantity'] = $this->findMatches($text, self::QUANTITY_WORDS);
        if (! empty($matched['quantity'])) {
            $score += 20;
        }

        $matched['unsure'] = $this->findMatches($text, self::UNSURE_WORDS);
        if (! empty($matched['unsure'])) {
            $score += 15;
        }

        $matched['urgency'] = $this->findMatches($text, self::URGENCY_WORDS);
        if (! empty($matched['urgency'])) {
            $score += 15;
        }

        $matched['value'] = $this->findMatches($text, self::VALUE_WORDS);
        if (! empty($matched['value'])) {
            $score += 20;
        }

        $matched['rare_era'] = $this->findMatches($text, self::RARE_ERA_WORDS);
        if (! empty($matched['rare_era'])) {
            $score += 15;
        }

        $matched['bargain'] = $this->findMatches($text, self::BARGAIN_WORDS);
        if (! empty($matched['bargain'])) {
            $score -= 15;
        }

        return $score;
    }

    private function scoreByPhotos(int $photosCount): int
    {
        return match (true) {
            $photosCount > 8 => -15,
            $photosCount >= 3 => 10,
            default => 0,
        };
    }

    private function scoreByAge(OlxAd $ad): int
    {
        if (! $ad->published_at) {
            return 0;
        }

        $days = $ad->published_at->diffInDays(now());

        return match (true) {
            $days > 30 => -30,
            $days > 14 => -15,
            default => 0,
        };
    }

    private function scoreBySeller(OlxAd $ad): int
    {
        $score = 0;

        $profile = $ad->seller_id
            ? SellerProfile::where('seller_id', $ad->seller_id)->first()
            : null;

        if ($profile?->is_dealer) {
            return -50;
        }

        // Кількість оголошень на OLX
        $olxCount = $profile?->olx_ads_count ?? $ad->seller_ads_count;
        $score += match (true) {
            $olxCount < 5 => 10,
            $olxCount > 100 => -40,
            $olxCount > 50 => -25,
            $olxCount > 20 => -15,
            default => 0,
        };

        // Кількість оголошень у нашій БД
        $dbCount = $profile?->db_ads_count ?? 0;
        $score += match (true) {
            $dbCount > 30 => -30,
            $dbCount > 15 => -20,
            $dbCount > 5 => -10,
            default => 0,
        };

        // Середній score цього продавця низький — погана ознака
        if ($profile && $profile->analyzed_count >= 3 && $profile->avg_base_score < 30) {
            $score -= 10;
        }

        if (($profile?->seller_rating ?? $ad->seller_rating) > 4.8) {
            $score -= 5;
        }

        return $score;
    }

    private function isRepost(OlxAd $ad): bool
    {
        if (! $ad->seller_id || ! $ad->title || ! $ad->price) {
            return false;
        }

        return OlxAd::where('id', '!=', $ad->id)
            ->where('seller_id', $ad->seller_id)
            ->where('price', $ad->price)
            ->where('title', $ad->title)
            ->whereHas('analyses', fn ($q) => $q->where('status', 'completed'))
            ->exists();
    }

    private function scoreSellerProfessionalism(OlxAd $ad): int
    {
        $score = 0;

        // Мало объявлений = вероятная ошибка в цене
        if ($ad->seller_ads_count < 3) {
            $score += 20;
        } elseif ($ad->seller_ads_count < 5) {
            $score += 10;
        }

        // Много объявлений = магазин, цена завышена
        if ($ad->seller_ads_count > 50) {
            $score -= 15;
        } elseif ($ad->seller_ads_count > 20) {
            $score -= 10;
        } elseif ($ad->seller_ads_count > 10) {
            $score -= 5;
        }

        // Низкий рейтинг = менее внимательны к цене
        if ($ad->seller_rating < 4.5) {
            $score += 10;
        }

        // Высокий рейтинг = знают цены
        if ($ad->seller_rating > 4.9) {
            $score -= 5;
        }

        return $score;
    }

    private function scoreByUrgencyFlags(?array $flags): int
    {
        if (empty($flags)) {
            return 0;
        }

        $score = 0;

        // Срочность = возможность ошибки в цене
        if (in_array('urgency', $flags) || in_array('urgent_today', $flags) || in_array('urgent_soon', $flags)) {
            $score += 15;
        }

        // Переезд = высокая вероятность низкой цены
        if (in_array('relocation', $flags)) {
            $score += 15;
        }

        // Закрытие коллекции = хочет быстро избавиться
        if (in_array('collection_closing', $flags)) {
            $score += 10;
        }

        // Торгуется = знает про цену
        if (in_array('negotiable', $flags)) {
            $score -= 5;
        }

        // Позитивные сигналы: по металлу, по курсу
        if (in_array('at_melt', $flags) || in_array('at_rate', $flags)) {
            $score -= 10;
        }

        return $score;
    }

    private function findMatches(string $text, array $words): array
    {
        $matches = [];
        foreach ($words as $word) {
            if (mb_strpos($text, $word) !== false) {
                $matches[] = $word;
            }
        }

        return $matches;
    }
}
