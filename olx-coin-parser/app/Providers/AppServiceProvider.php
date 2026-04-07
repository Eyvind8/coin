<?php

namespace App\Providers;

use App\Contracts\AlertNotifierInterface;
use App\Contracts\CoinAnalyzerInterface;
use App\Contracts\CoinScorerInterface;
use App\Contracts\ExchangeRateInterface;
use App\Services\Analyzers\ClaudeAiAnalyzer;
use App\Services\Analyzers\CoinBaseScorer;
use App\Services\Analyzers\GeminiAiAnalyzer;
use App\Services\Analyzers\NullCoinAnalyzer;
use App\Services\Exchange\FixedExchangeRate;
use App\Services\Notifications\TelegramNotifier;
use App\Services\PriceComparison\NumistaFetcher;
use App\Services\PriceComparison\PriceComparisonEngine;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CoinScorerInterface::class, CoinBaseScorer::class);

        $this->app->bind(ExchangeRateInterface::class, FixedExchangeRate::class);

        $this->app->bind(CoinAnalyzerInterface::class, fn () => match (config('services.ai.provider')) {
            'claude' => new ClaudeAiAnalyzer(
                apiKey: config('services.anthropic.api_key') ?? '',
                model: config('services.anthropic.model') ?? 'claude-sonnet-4-6',
            ),
            'gemini' => new GeminiAiAnalyzer(
                apiKey: config('services.gemini.api_key') ?? '',
                model: config('services.gemini.model') ?? 'gemini-1.5-flash',
            ),
            default => new NullCoinAnalyzer,
        });

        $this->app->bind(AlertNotifierInterface::class, fn () => new TelegramNotifier(
            botToken: config('services.telegram.bot_token'),
            chatId: config('services.telegram.chat_id'),
        ));

        $this->app->bind(PriceComparisonEngine::class, fn ($app) => new PriceComparisonEngine(
            fetchers: [
                new NumistaFetcher(apiKey: config('services.numista.api_key')),
            ],
            aiAnalyzer: $app->make(CoinAnalyzerInterface::class),
            exchangeRate: $app->make(ExchangeRateInterface::class),
        ));
    }

    public function boot(): void
    {
        //
    }
}
