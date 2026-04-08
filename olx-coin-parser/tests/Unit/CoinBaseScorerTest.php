<?php

namespace Tests\Unit;

use App\Models\CoinAnalysis;
use App\Models\OlxAd;
use App\Models\SellerProfile;
use App\Services\Analyzers\CoinBaseScorer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CoinBaseScorerTest extends TestCase
{
    use RefreshDatabase;

    private CoinBaseScorer $scorer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scorer = new CoinBaseScorer;
    }

    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
    }

    protected function afterRefreshingDatabase(): void
    {
        DB::statement('CREATE TABLE IF NOT EXISTS olx_ads (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            olx_id TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            price INTEGER NOT NULL,
            currency TEXT DEFAULT "UAH",
            description TEXT,
            raw_data TEXT,
            url TEXT NOT NULL,
            photos_count INTEGER DEFAULT 0,
            category TEXT,
            seller_id TEXT,
            seller_name TEXT,
            seller_ads_count INTEGER DEFAULT 0,
            seller_rating NUMERIC DEFAULT 0,
            status TEXT DEFAULT "active",
            published_at TEXT,
            first_seen_at TEXT,
            last_updated_at TEXT,
            removed_at TEXT,
            created_at TEXT,
            updated_at TEXT
        )');

        DB::statement('CREATE TABLE IF NOT EXISTS seller_profiles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            seller_id TEXT NOT NULL UNIQUE,
            seller_name TEXT,
            seller_rating NUMERIC DEFAULT 0,
            olx_ads_count INTEGER DEFAULT 0,
            db_ads_count INTEGER DEFAULT 0,
            analyzed_count INTEGER DEFAULT 0,
            skip_count INTEGER DEFAULT 0,
            pass_count INTEGER DEFAULT 0,
            ok_count INTEGER DEFAULT 0,
            good_count INTEGER DEFAULT 0,
            gold_count INTEGER DEFAULT 0,
            avg_base_score NUMERIC DEFAULT 0,
            is_dealer INTEGER DEFAULT 0,
            last_seen_at TEXT,
            created_at TEXT,
            updated_at TEXT
        )');

        DB::statement('CREATE TABLE IF NOT EXISTS coin_analyses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            olx_ad_id INTEGER NOT NULL,
            base_score INTEGER DEFAULT 0,
            ai_analysis TEXT,
            price_comparison TEXT,
            verdict TEXT DEFAULT "UNKNOWN",
            margin_percent NUMERIC DEFAULT 0,
            profit_uah INTEGER DEFAULT 0,
            risk_score INTEGER DEFAULT 0,
            status TEXT DEFAULT "pending",
            analyzed_at TEXT,
            created_at TEXT,
            updated_at TEXT,
            FOREIGN KEY (olx_ad_id) REFERENCES olx_ads(id) ON DELETE CASCADE
        )');
    }

    // -------------------------------------------------------------------------
    // Instant-zero blockers
    // -------------------------------------------------------------------------

    public function test_returns_zero_for_fake_keyword_in_title(): void
    {
        $ad = OlxAd::factory()->create(['title' => 'Сувенирная монета', 'description' => 'Хорошая монета.']);
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_for_fake_keyword_in_description(): void
    {
        $ad = OlxAd::factory()->create(['title' => 'Монета', 'description' => 'Это реплика старинной монеты.']);
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_for_ukrainian_fake_keyword_in_title(): void
    {
        $ad = OlxAd::factory()->create(['title' => 'Сувенірна монета', 'description' => 'test']);
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_for_ukrainian_fake_keyword_in_description(): void
    {
        $ad = OlxAd::factory()->create(['title' => 'Монета', 'description' => 'Це копія старовинної монети.']);
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_for_ukrainian_pidrobka_keyword(): void
    {
        $ad = OlxAd::factory()->create(['title' => 'Монета підробка', 'description' => 'test']);
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_for_expert_keyword(): void
    {
        $ad = OlxAd::factory()->withExpertKeyword()->create();
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_for_catalog_keyword(): void
    {
        $ad = OlxAd::factory()->withCatalogKeyword()->create();
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_for_relist_keyword(): void
    {
        $ad = OlxAd::factory()->withRelistKeyword()->create();
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_when_no_photos(): void
    {
        $ad = OlxAd::factory()->noPhotos()->create();
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_when_price_over_50000(): void
    {
        $ad = OlxAd::factory()->expensive()->create();
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_when_ad_older_than_60_days(): void
    {
        $ad = OlxAd::factory()->oldAd(65)->create();
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_returns_zero_when_already_analyzed(): void
    {
        $ad = OlxAd::factory()->create();
        CoinAnalysis::factory()->create(['olx_ad_id' => $ad->id, 'status' => 'completed']);

        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_does_not_block_pending_analysis(): void
    {
        $ad = OlxAd::factory()->create();
        CoinAnalysis::factory()->create(['olx_ad_id' => $ad->id, 'status' => 'pending']);

        $this->assertGreaterThan(0, $this->scorer->score($ad));
    }

    // -------------------------------------------------------------------------
    // scoreByPrice
    // -------------------------------------------------------------------------

    public function test_price_under_200_gives_25_points(): void
    {
        $ad = OlxAd::factory()->create(['price' => 100, 'description' => null, 'photos_count' => 3]);
        $score = $this->scorer->score($ad);

        // baseline: price(25) + description(20, null=0 words) + photos(10) = 55
        $this->assertGreaterThanOrEqual(25, $score);
    }

    public function test_price_200_to_499_gives_15_points(): void
    {
        $adLow = OlxAd::factory()->pricedAt(100)->create(['description' => 'test']);
        $adMid = OlxAd::factory()->pricedAt(300)->create(['description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adMid), $this->scorer->score($adLow));
    }

    public function test_price_5000_or_more_penalizes_20_points(): void
    {
        $adNormal = OlxAd::factory()->pricedAt(500)->create(['description' => 'test']);
        $adExpensive = OlxAd::factory()->pricedAt(5000)->create(['description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adExpensive), $this->scorer->score($adNormal));
    }

    public function test_price_exactly_50000_does_not_instant_block(): void
    {
        // boundary: > 50000 blocks, exactly 50000 does not
        $ad = OlxAd::factory()->pricedAt(50000)->create(['description' => 'test']);
        $this->assertGreaterThan(0, $this->scorer->score($ad));
    }

    public function test_price_50001_returns_zero(): void
    {
        $ad = OlxAd::factory()->pricedAt(50001)->create();
        $this->assertSame(0, $this->scorer->score($ad));
    }

    public function test_price_49999_does_not_instant_block(): void
    {
        $ad = OlxAd::factory()->pricedAt(49999)->create(['description' => 'test']);
        $this->assertGreaterThan(0, $this->scorer->score($ad));
    }

    // -------------------------------------------------------------------------
    // scoreByDescription
    // -------------------------------------------------------------------------

    // Note: str_word_count() is NOT Unicode-aware — Cyrillic returns 0 words.
    // Tests use ASCII words to reliably test the 3 scoring tiers.

    public function test_short_description_under_20_words_adds_20_points(): void
    {
        // 8 words (ASCII) → < 20 → +20; 30 words → 20-49 → +10
        $adShort = OlxAd::factory()->create(['title' => 'item', 'description' => str_repeat('word ', 8)]);
        $adMedium = OlxAd::factory()->create(['title' => 'item', 'description' => str_repeat('word ', 30)]);

        $this->assertGreaterThan($this->scorer->score($adMedium), $this->scorer->score($adShort));
    }

    public function test_description_20_to_49_words_adds_10_points(): void
    {
        // 30 words → +10; 110 words → -25
        $adMedium = OlxAd::factory()->create(['title' => 'item', 'description' => str_repeat('word ', 30)]);
        $adLong = OlxAd::factory()->create(['title' => 'item', 'description' => str_repeat('word ', 110)]);

        $this->assertGreaterThan($this->scorer->score($adLong), $this->scorer->score($adMedium));
    }

    public function test_long_description_over_100_words_penalizes_25_points(): void
    {
        $adMedium = OlxAd::factory()->create(['title' => 'item', 'description' => str_repeat('word ', 30)]);
        $adLong = OlxAd::factory()->create(['title' => 'item', 'description' => str_repeat('word ', 110)]);

        $diff = $this->scorer->score($adMedium) - $this->scorer->score($adLong);
        $this->assertSame(35, $diff); // +10 vs -25 = 35 difference
    }

    public function test_null_description_treated_as_zero_words(): void
    {
        $ad = OlxAd::factory()->create(['description' => null]);
        $this->assertGreaterThan(0, $this->scorer->score($ad));
    }

    // -------------------------------------------------------------------------
    // scoreByKeywords
    // -------------------------------------------------------------------------

    public function test_quantity_word_adds_points(): void
    {
        $adWithKeyword = OlxAd::factory()->create(['description' => 'Продам набор монет.']);
        $adWithout = OlxAd::factory()->create(['description' => 'Продам монету.']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithKeyword));
    }

    public function test_ukrainian_quantity_word_adds_points(): void
    {
        $adWithKeyword = OlxAd::factory()->create(['title' => 'item', 'description' => 'Продам набір монет.']);
        $adWithout = OlxAd::factory()->create(['title' => 'item', 'description' => 'Продам.']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithKeyword));
    }

    public function test_ukrainian_collection_word_adds_points(): void
    {
        $adWithKeyword = OlxAd::factory()->create(['title' => 'item', 'description' => 'Велика колекція монет.']);
        $adWithout = OlxAd::factory()->create(['title' => 'item', 'description' => 'Продам.']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithKeyword));
    }

    public function test_unsure_word_adds_points(): void
    {
        $adWithKeyword = OlxAd::factory()->create(['description' => 'Не разбираюсь в монетах, наследство.']);
        $adWithout = OlxAd::factory()->create(['description' => 'Монета в хорошем состоянии.']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithKeyword));
    }

    public function test_ukrainian_unsure_word_adds_points(): void
    {
        $adWithKeyword = OlxAd::factory()->create(['title' => 'item', 'description' => 'Не розбираюсь у монетах.']);
        $adWithout = OlxAd::factory()->create(['title' => 'item', 'description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithKeyword));
    }

    public function test_ukrainian_spadshchyna_adds_points(): void
    {
        $adWithKeyword = OlxAd::factory()->create(['title' => 'item', 'description' => 'Монети зі спадщини.']);
        $adWithout = OlxAd::factory()->create(['title' => 'item', 'description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithKeyword));
    }

    public function test_urgency_word_adds_points(): void
    {
        $adUrgent = OlxAd::factory()->create(['description' => 'Срочно продам монету!']);
        $adNormal = OlxAd::factory()->create(['description' => 'Монета в хорошем состоянии.']);

        $this->assertGreaterThan($this->scorer->score($adNormal), $this->scorer->score($adUrgent));
    }

    public function test_ukrainian_urgency_word_adds_points(): void
    {
        $adUrgent = OlxAd::factory()->create(['title' => 'item', 'description' => 'Терміново продам монету!']);
        $adNormal = OlxAd::factory()->create(['title' => 'item', 'description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adNormal), $this->scorer->score($adUrgent));
    }

    public function test_value_word_adds_points(): void
    {
        // Use neutral title to isolate the keyword effect in description
        $adWithValue = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'серебро 925 хорошее.']);
        $adWithout = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'something here.']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithValue));
    }

    public function test_ukrainian_sribna_value_word_adds_points(): void
    {
        $adWithValue = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'Срібна монета.']);
        $adWithout = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'something here.']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithValue));
    }

    public function test_ukrainian_srsr_value_word_adds_points(): void
    {
        // 'СРСР' (Ukrainian) vs 'СССР' (Russian) — different strings, must both match
        $adWithValue = OlxAd::factory()->create(['title' => 'Монети СРСР', 'description' => 'test']);
        $adWithout = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'something here.']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithValue));
    }

    public function test_ukrainian_monety_plural_adds_points(): void
    {
        $adWithValue = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'Монети радянські.']);
        $adWithout = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'something here.']);

        $this->assertGreaterThan($this->scorer->score($adWithout), $this->scorer->score($adWithValue));
    }

    public function test_rare_era_word_adds_points(): void
    {
        // Use neutral title without rare-era words
        $adRare = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'монета 1850 года.']);
        $adNormal = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'something here.']);

        $this->assertGreaterThan($this->scorer->score($adNormal), $this->scorer->score($adRare));
    }

    public function test_ukrainian_rubli_plural_adds_points(): void
    {
        // 'рублі' and 'рублів' are Ukrainian plurals — 'рубль' substring does NOT match them
        $adRare = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'Ювілейні рублі СРСР.']);
        $adNormal = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'something here.']);

        $this->assertGreaterThan($this->scorer->score($adNormal), $this->scorer->score($adRare));
    }

    public function test_ukrainian_rubliv_genitive_adds_points(): void
    {
        $adRare = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'Набір рублів.']);
        $adNormal = OlxAd::factory()->create(['title' => 'item for sale', 'description' => 'something here.']);

        $this->assertGreaterThan($this->scorer->score($adNormal), $this->scorer->score($adRare));
    }

    public function test_bargain_word_penalizes_points(): void
    {
        $adBargain = OlxAd::factory()->create(['description' => 'Монета, торг уместен.']);
        $adNormal = OlxAd::factory()->create(['description' => 'Монета в хорошем состоянии.']);

        $this->assertGreaterThan($this->scorer->score($adBargain), $this->scorer->score($adNormal));
    }

    // -------------------------------------------------------------------------
    // scoreByPhotos
    // -------------------------------------------------------------------------

    public function test_3_to_8_photos_adds_10_points(): void
    {
        $adFewPhotos = OlxAd::factory()->create(['photos_count' => 1, 'description' => 'test']);
        $adGoodPhotos = OlxAd::factory()->create(['photos_count' => 5, 'description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adFewPhotos), $this->scorer->score($adGoodPhotos));
    }

    public function test_more_than_8_photos_penalizes_15_points(): void
    {
        $adGoodPhotos = OlxAd::factory()->create(['photos_count' => 5, 'description' => 'test']);
        $adManyPhotos = OlxAd::factory()->manyPhotos()->create(['description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adManyPhotos), $this->scorer->score($adGoodPhotos));
    }

    public function test_exactly_3_photos_gets_bonus(): void
    {
        $ad2 = OlxAd::factory()->create(['photos_count' => 2, 'description' => 'test']);
        $ad3 = OlxAd::factory()->create(['photos_count' => 3, 'description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($ad2), $this->scorer->score($ad3));
    }

    public function test_exactly_8_photos_still_gets_bonus(): void
    {
        $ad8 = OlxAd::factory()->create(['photos_count' => 8, 'description' => 'test']);
        $ad9 = OlxAd::factory()->create(['photos_count' => 9, 'description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($ad9), $this->scorer->score($ad8));
    }

    // -------------------------------------------------------------------------
    // scoreByAge
    // -------------------------------------------------------------------------

    public function test_fresh_ad_no_age_penalty(): void
    {
        $fresh = OlxAd::factory()->recentAd(3)->create(['description' => 'test']);
        $old14 = OlxAd::factory()->recentAd(15)->create(['description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($old14), $this->scorer->score($fresh));
    }

    public function test_ad_older_than_14_days_penalizes_15_points(): void
    {
        $fresh = OlxAd::factory()->recentAd(3)->create(['description' => 'test']);
        $old = OlxAd::factory()->recentAd(20)->create(['description' => 'test']);

        $diff = $this->scorer->score($fresh) - $this->scorer->score($old);
        $this->assertSame(15, $diff);
    }

    public function test_ad_older_than_30_days_penalizes_30_points(): void
    {
        $fresh = OlxAd::factory()->recentAd(3)->create(['description' => 'test']);
        $old = OlxAd::factory()->recentAd(35)->create(['description' => 'test']);

        $diff = $this->scorer->score($fresh) - $this->scorer->score($old);
        $this->assertSame(30, $diff);
    }

    public function test_null_published_at_returns_no_age_penalty(): void
    {
        $adNoDate = OlxAd::factory()->create(['published_at' => null, 'description' => 'test']);
        $adFresh = OlxAd::factory()->recentAd(3)->create(['description' => 'test']);

        $this->assertSame($this->scorer->score($adFresh), $this->scorer->score($adNoDate));
    }

    // -------------------------------------------------------------------------
    // scoreBySeller
    // -------------------------------------------------------------------------

    public function test_dealer_profile_returns_heavily_penalized_score(): void
    {
        $sellerId = 'dealer_001';
        SellerProfile::factory()->dealer()->create(['seller_id' => $sellerId]);
        $ad = OlxAd::factory()->withSeller($sellerId)->create(['description' => 'test']);

        $adNormal = OlxAd::factory()->create(['description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($ad), $this->scorer->score($adNormal));
    }

    public function test_new_seller_adds_points(): void
    {
        $sellerId = 'new_seller_001';
        SellerProfile::factory()->newSeller()->create(['seller_id' => $sellerId]);
        $adNew = OlxAd::factory()->withSeller($sellerId)->create(['description' => 'test']);

        $sellerId2 = 'normal_seller_001';
        SellerProfile::factory()->create(['seller_id' => $sellerId2, 'olx_ads_count' => 30]);
        $adNormal = OlxAd::factory()->withSeller($sellerId2)->create(['description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adNormal), $this->scorer->score($adNew));
    }

    public function test_power_seller_penalizes_score(): void
    {
        $sellerId = 'power_seller_001';
        SellerProfile::factory()->powerSeller()->create(['seller_id' => $sellerId]);
        $adPower = OlxAd::factory()->withSeller($sellerId)->create(['description' => 'test']);

        $adNormal = OlxAd::factory()->create(['seller_ads_count' => 10, 'description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adPower), $this->scorer->score($adNormal));
    }

    public function test_seller_with_poor_history_penalizes_score(): void
    {
        // Fix olx_ads_count to isolate avg_base_score effect (avoid random values)
        $sellerId = 'poor_seller_001';
        SellerProfile::factory()->withPoorHistory()->create([
            'seller_id' => $sellerId,
            'olx_ads_count' => 10,
            'db_ads_count' => 0,
        ]);
        $adPoor = OlxAd::factory()->withSeller($sellerId)->create(['description' => 'test']);

        $sellerId2 = 'good_seller_001';
        SellerProfile::factory()->create([
            'seller_id' => $sellerId2,
            'analyzed_count' => 5,
            'avg_base_score' => 60,
            'olx_ads_count' => 10,
            'db_ads_count' => 0,
        ]);
        $adGood = OlxAd::factory()->withSeller($sellerId2)->create(['description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adPoor), $this->scorer->score($adGood));
    }

    public function test_high_seller_rating_penalizes_5_points(): void
    {
        // Fix olx_ads_count and db_ads_count to isolate the seller_rating effect
        $sellerId = 'high_rating_001';
        SellerProfile::factory()->highRating()->create([
            'seller_id' => $sellerId,
            'olx_ads_count' => 10,
            'db_ads_count' => 0,
        ]);
        $adHighRating = OlxAd::factory()->withSeller($sellerId)->create(['description' => 'test']);

        $sellerId2 = 'normal_rating_001';
        SellerProfile::factory()->create([
            'seller_id' => $sellerId2,
            'seller_rating' => 4.5,
            'olx_ads_count' => 10,
            'db_ads_count' => 0,
        ]);
        $adNormal = OlxAd::factory()->withSeller($sellerId2)->create(['description' => 'test']);

        $this->assertGreaterThan($this->scorer->score($adHighRating), $this->scorer->score($adNormal));
    }

    public function test_ad_without_seller_id_does_not_crash(): void
    {
        $ad = OlxAd::factory()->withNoSellerId()->create(['description' => 'test']);
        $this->assertGreaterThanOrEqual(0, $this->scorer->score($ad));
    }

    // -------------------------------------------------------------------------
    // isRepost
    // -------------------------------------------------------------------------

    public function test_repost_returns_zero(): void
    {
        $sellerId = 'repost_seller_001';
        $original = OlxAd::factory()->withSeller($sellerId)->create([
            'title' => 'Монета 1 рубль',
            'price' => 500,
            'description' => 'test',
        ]);
        CoinAnalysis::factory()->create(['olx_ad_id' => $original->id, 'status' => 'completed']);

        $repost = OlxAd::factory()->withSeller($sellerId)->create([
            'title' => 'Монета 1 рубль',
            'price' => 500,
            'description' => 'test',
        ]);

        $this->assertSame(0, $this->scorer->score($repost));
    }

    public function test_same_seller_different_price_is_not_repost(): void
    {
        $sellerId = 'unique_seller_001';
        $original = OlxAd::factory()->withSeller($sellerId)->create([
            'title' => 'Монета 1 рубль',
            'price' => 500,
            'description' => 'test',
        ]);
        CoinAnalysis::factory()->create(['olx_ad_id' => $original->id, 'status' => 'completed']);

        $different = OlxAd::factory()->withSeller($sellerId)->create([
            'title' => 'Монета 1 рубль',
            'price' => 600,
            'description' => 'test',
        ]);

        $this->assertGreaterThan(0, $this->scorer->score($different));
    }

    // -------------------------------------------------------------------------
    // Score clamping
    // -------------------------------------------------------------------------

    public function test_score_never_exceeds_100(): void
    {
        $ad = OlxAd::factory()->create([
            'price' => 50,
            'description' => 'Срочно! Набор монет. Не разбираюсь, наследство. Серебро 1850 царская монета рубль.',
            'photos_count' => 5,
            'published_at' => now()->subDays(1),
            'seller_ads_count' => 3,
        ]);

        $this->assertLessThanOrEqual(100, $this->scorer->score($ad));
    }

    public function test_score_never_below_zero(): void
    {
        $ad = OlxAd::factory()->create([
            'price' => 8000,
            'description' => str_repeat('слово ', 110).' торг договоримось.',
            'photos_count' => 10,
            'published_at' => now()->subDays(35),
            'seller_ads_count' => 200,
        ]);

        $this->assertGreaterThanOrEqual(0, $this->scorer->score($ad));
    }

    // -------------------------------------------------------------------------
    // Combination scenarios
    // -------------------------------------------------------------------------

    public function test_ideal_ad_scores_high(): void
    {
        $sellerId = 'ideal_seller_001';
        SellerProfile::factory()->newSeller()->create(['seller_id' => $sellerId]);

        $ad = OlxAd::factory()->withSeller($sellerId)->create([
            'price' => 150,
            'title' => 'Монета серебро',
            'description' => 'Наследство. Не разбираюсь. Срочно продам.',
            'photos_count' => 5,
            'published_at' => now()->subDays(2),
        ]);

        $this->assertGreaterThanOrEqual(60, $this->scorer->score($ad));
    }

    public function test_junk_ad_scores_low(): void
    {
        $sellerId = 'junk_seller_001';
        SellerProfile::factory()->powerSeller()->withPoorHistory()->create(['seller_id' => $sellerId]);

        $ad = OlxAd::factory()->withSeller($sellerId)->create([
            'price' => 6000,
            'description' => str_repeat('слово ', 110).' торг.',
            'photos_count' => 9,
            'published_at' => now()->subDays(40),
        ]);

        $this->assertLessThan(40, $this->scorer->score($ad));
    }
}
