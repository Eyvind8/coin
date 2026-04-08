<?php

namespace App\Services\Analyzers;

use App\Contracts\CoinScorerInterface;
use App\Models\OlxAd;
use App\Models\SellerProfile;

class CoinBaseScorer implements CoinScorerInterface
{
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
        $score = 0;
        $text = mb_strtolower($ad->title.' '.$ad->description);

        // Вже аналізувалось раніше — не витрачаємо токени повторно
        if ($ad->analyses()->where('status', 'completed')->exists()) {
            return 0;
        }

        // Те саме оголошення перевиставлене з новим olx_id
        if ($this->isRepost($ad)) {
            return 0;
        }

        // Миттєвий 0 — явний брак
        if ($this->containsAny($text, self::FAKE_WORDS)) {
            return 0;
        }

        if ($ad->photos_count === 0) {
            return 0;
        }

        if ($ad->price > 50000) {
            return 0;
        }

        if ($ad->published_at && $ad->published_at->diffInDays(now()) > 60) {
            return 0;
        }

        // Миттєвий 0 — продавець знає ціну
        if ($this->containsAny($text, self::EXPERT_WORDS)) {
            return 0;
        }

        if ($this->containsAny($text, self::CATALOG_WORDS)) {
            return 0;
        }

        if ($this->containsAny($text, self::RELIST_WORDS)) {
            return 0;
        }

        $score += $this->scoreByPrice($ad->price);
        $score += $this->scoreByDescription($ad->description);
        $score += $this->scoreByKeywords($text);
        $score += $this->scoreByPhotos($ad->photos_count);
        $score += $this->scoreBySeller($ad);
        $score += $this->scoreByAge($ad);

        return min(max($score, 0), 100);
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

    private function scoreByKeywords(string $text): int
    {
        $score = 0;

        if ($this->containsAny($text, self::QUANTITY_WORDS)) {
            $score += 20;
        }

        if ($this->containsAny($text, self::UNSURE_WORDS)) {
            $score += 15;
        }

        if ($this->containsAny($text, self::URGENCY_WORDS)) {
            $score += 15;
        }

        if ($this->countMatches($text, self::VALUE_WORDS) >= 1) {
            $score += 20;
        }

        if ($this->containsAny($text, self::RARE_ERA_WORDS)) {
            $score += 15;
        }

        if ($this->containsAny($text, self::BARGAIN_WORDS)) {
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

    private function containsAny(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (mb_strpos($text, $word) !== false) {
                return true;
            }
        }

        return false;
    }

    private function countMatches(string $text, array $words): int
    {
        $count = 0;

        foreach ($words as $word) {
            if (mb_strpos($text, $word) !== false) {
                $count++;
            }
        }

        return $count;
    }
}
