<?php

namespace App\Console\Commands;

use App\Jobs\AnalyzeCoinAdJob;
use App\Models\OlxAd;
use Illuminate\Console\Command;

class AnalyzeCoinsCommand extends Command
{
    protected $signature = 'olx:analyze {--limit=20} {--force : Re-analyze already analyzed ads}';
    protected $description = 'Dispatch analysis jobs for unanalyzed coin ads';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        $force = $this->option('force');

        $query = OlxAd::active();

        if (!$force) {
            $query->unanalyzed();
        }

        $ads = $query->orderByDesc('created_at')->limit($limit)->get();

        if ($ads->isEmpty()) {
            $this->info('No ads to analyze');
            return self::SUCCESS;
        }

        $this->info("Dispatching {$ads->count()} analysis jobs...");

        foreach ($ads as $ad) {
            AnalyzeCoinAdJob::dispatch($ad);
            $this->line("  Dispatched: {$ad->title}");
        }

        $this->info('All jobs dispatched. Run queue worker to process.');

        return self::SUCCESS;
    }
}
