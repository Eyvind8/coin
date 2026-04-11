<?php

namespace App\Jobs;

use App\Contracts\AlertNotifierInterface;
use App\Contracts\CoinAnalyzerInterface;
use App\Contracts\CoinScorerInterface;
use App\Enums\Verdict;
use App\Models\CoinAnalysis;
use App\Models\OlxAd;
use App\Services\Analyzers\CoinBaseScorer;
use App\Services\Parsers\SellerProfileUpdater;
use App\Services\PriceComparison\PriceComparisonEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class AnalyzeCoinAdJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 2;

    public array $backoff = [60, 300];

    public function __construct(
        private readonly OlxAd $ad,
    ) {}

    public function handle(
        CoinScorerInterface $scorer,
        CoinAnalyzerInterface $aiAnalyzer,
        PriceComparisonEngine $comparisonEngine,
        AlertNotifierInterface $notifier,
        SellerProfileUpdater $profileUpdater,
    ): void {
        $analysis = null;

        try {
            Log::info("Analyzing ad: {$this->ad->id}");

            $scoreResult = $scorer->scoreDetailed($this->ad);
            $baseScore = $scoreResult['total'];
            Log::info("Base score: {$baseScore}", ['breakdown' => $scoreResult]);

            if ($baseScore < CoinBaseScorer::MIN_SCORE) {
                Log::info('Base score too low, skipping detailed analysis', [
                    'early_exit' => $scoreResult['early_exit'],
                ]);

                CoinAnalysis::create([
                    'olx_ad_id' => $this->ad->id,
                    'base_score' => $baseScore,
                    'score_breakdown' => $scoreResult,
                    'status' => 'skipped',
                ]);

                return;
            }

            $analysis = CoinAnalysis::create([
                'olx_ad_id' => $this->ad->id,
                'base_score' => $baseScore,
                'score_breakdown' => $scoreResult,
                'status' => 'analyzing',
            ]);

            $aiData = $aiAnalyzer->analyze($this->ad);
            $analysis->update(['ai_analysis' => $aiData]);
            Log::info('AI analysis complete');

            $comparisonData = $comparisonEngine->analyze($this->ad, $analysis);

            $analysis->update([
                'price_comparison' => $comparisonData,
                'prices' => $comparisonData['prices'] ?? null,
                'is_fresh_deal' => $comparisonData['is_fresh_deal'] ?? false,
                'verdict' => $comparisonData['verdict'] ?? Verdict::Unknown->value,
                'margin_percent' => $comparisonData['margin_percent'] ?? 0,
                'profit_uah' => $comparisonData['profit_uah'] ?? 0,
                'risk_score' => $comparisonData['risk_score'] ?? 0,
                'status' => 'completed',
                'analyzed_at' => now(),
            ]);

            Log::info("Analysis complete. Verdict: {$comparisonData['verdict']}");

            $profileUpdater->updateFromAnalysis($this->ad, $analysis);

            if (in_array($comparisonData['verdict'], [Verdict::Platinum->value, Verdict::Good->value])) {
                Log::info('Sending alert notification...');
                $notifier->notify($this->ad, $analysis);
            }
        } catch (\Throwable $e) {
            Log::error('Analysis failed: '.$e->getMessage());

            if ($analysis) {
                $analysis->update(['status' => 'failed']);
            }

            throw $e;
        }
    }
}
