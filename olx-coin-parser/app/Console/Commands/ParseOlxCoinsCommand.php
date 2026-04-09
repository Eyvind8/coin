<?php

namespace App\Console\Commands;

use App\Jobs\AnalyzeCoinAdJob;
use App\Models\OlxAd;
use App\Services\Parsers\NumismaticFilter;
use App\Services\Parsers\OlxAdSaver;
use App\Services\Parsers\OlxDetailsFetcher;
use App\Services\Parsers\OlxHtmlParser;
use App\Services\Parsers\OlxSearchFetcher;
use Illuminate\Console\Command;

class ParseOlxCoinsCommand extends Command
{
    protected $signature = 'olx:parse {--query=монеты} {--limit=50} {--category : Scrape collectibles category instead of keyword search} {--analyze : Dispatch analysis jobs after parsing}';

    protected $description = 'Parse coin listings from OLX';

    public function __construct(
        private readonly OlxSearchFetcher $searchFetcher,
        private readonly OlxHtmlParser $htmlParser,
        private readonly OlxDetailsFetcher $detailsFetcher,
        private readonly OlxAdSaver $adSaver,
        private readonly NumismaticFilter $numismaticFilter,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        $shouldAnalyze = $this->option('analyze');
        $useCategory = $this->option('category');

        if ($useCategory) {
            $this->info('🔍 Скрейпінг категорії OLX: колекціонування (ліміт: '.$limit.')');
            $htmlPages = $this->searchFetcher->fetchCategory(OlxSearchFetcher::BASE_COLLECTIBLES_URL, $limit);
        } else {
            $query = $this->option('query');
            $this->info("🔍 Пошук на OLX: \"{$query}\" (ліміт: {$limit})");
            $htmlPages = $this->searchFetcher->fetchListings($query, $limit);
        }

        if (empty($htmlPages)) {
            $this->warn('❌ OLX не повернув результатів');

            return self::SUCCESS;
        }

        $listings = [];
        foreach ($htmlPages as $html) {
            $listings = array_merge($listings, $this->htmlParser->parseSearchResults($html));
        }

        if ($useCategory) {
            $total = count($listings);
            $listings = $this->numismaticFilter->filterListings($listings);
            $filtered = $total - count($listings);
            $this->info("📋 Знайдено оголошень: {$total} (відфільтровано не-нумізматики: {$filtered})");
        } else {
            $this->info('📋 Знайдено оголошень: '.count($listings));
        }

        $listings = array_slice($listings, 0, $limit);

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $adsForAnalysis = [];

        foreach ($listings as $index => $listing) {
            $num = $index + 1;
            $this->line("  [{$num}/".count($listings)."] {$listing['title']} — {$listing['price']} UAH");

            try {
                $this->line('       ↳ Завантаження деталей...');
                $details = $this->detailsFetcher->fetch($listing['url']);
                $result = $this->adSaver->save($listing, $details);

                match ($result) {
                    'created' => $created++,
                    'updated' => $updated++,
                    default => $skipped++,
                };

                $statusIcon = match ($result) {
                    'created' => '✅ збережено',
                    'updated' => '🔄 оновлено',
                    'skipped_dealer' => '⏭  пропущено (дилер)',
                    'skipped_not_numismatic' => '⏭  пропущено (не нумізматика)',
                    'skipped_too_old' => '⏭  пропущено (старе оголошення)',
                    default => "— {$result}",
                };

                $photos = $details['photos_count'] ?? $listing['photos_count'] ?? 0;
                $seller = $details['seller_name'] ?? $listing['seller_name'] ?? '?';
                $this->line("       ↳ {$statusIcon} | фото: {$photos} | продавець: {$seller}");

                if ($shouldAnalyze && $result === 'created') {
                    $ad = OlxAd::where('url', $listing['url'])->first();
                    if ($ad) {
                        $adsForAnalysis[] = $ad;
                    }
                }
            } catch (\Exception $e) {
                $skipped++;
                $this->error('       ↳ ❌ Помилка: '.$e->getMessage());

                continue;
            }
        }

        $this->newLine();
        $this->info("📊 Результат: ✅ {$created} нових | 🔄 {$updated} оновлено | ⏭  {$skipped} пропущено");

        if ($shouldAnalyze) {
            if (! empty($adsForAnalysis)) {
                $this->newLine();
                $this->info('🤖 Відправлено на аналіз: '.count($adsForAnalysis).' оголошень');
                foreach ($adsForAnalysis as $ad) {
                    $this->line("   • {$ad->title}");
                    AnalyzeCoinAdJob::dispatch($ad);
                }
            } else {
                $this->line('ℹ️  Нових оголошень для аналізу немає (всі вже в БД)');
            }
        }

        return self::SUCCESS;
    }
}
