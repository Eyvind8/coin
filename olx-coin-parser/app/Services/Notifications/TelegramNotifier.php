<?php

namespace App\Services\Notifications;

use App\Contracts\AlertNotifierInterface;
use App\Enums\Verdict;
use App\Models\CoinAnalysis;
use App\Models\OlxAd;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramNotifier implements AlertNotifierInterface
{
    private const API_URL = 'https://api.telegram.org/bot';

    public function __construct(
        private readonly string $botToken,
        private readonly string $chatId,
    ) {}

    public function notify(OlxAd $ad, CoinAnalysis $analysis): void
    {
        $message = $this->formatMessage($ad, $analysis);

        try {
            $response = Http::post(self::API_URL.$this->botToken.'/sendMessage', [
                'chat_id' => $this->chatId,
                'text' => $message,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => false,
            ]);

            if ($response->successful()) {
                Log::info("Telegram alert sent for ad: {$ad->id}");

                \DB::table('telegram_alerts')->insert([
                    'coin_analysis_id' => $analysis->id,
                    'message' => $message,
                    'sent_at' => now(),
                    'created_at' => now(),
                ]);
            } else {
                Log::error('Telegram send failed', ['status' => $response->status()]);
            }
        } catch (\Exception $e) {
            Log::error('Telegram notification error: '.$e->getMessage());
        }
    }

    public function sendTestMessage(): bool
    {
        try {
            $response = Http::post(self::API_URL.$this->botToken.'/sendMessage', [
                'chat_id' => $this->chatId,
                'text' => "OLX Coin Parser - test message!\nBot is configured correctly.",
            ]);

            return $response->successful();
        } catch (\Exception) {
            return false;
        }
    }

    private function sanitizeUrl(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST) ?? '';

        return str_ends_with($host, 'olx.ua') ? $url : 'https://www.olx.ua';
    }

    private function formatMessage(OlxAd $ad, CoinAnalysis $analysis): string
    {
        $comparison = $analysis->price_comparison ?? [];
        $ai = $analysis->ai_analysis ?? [];
        $verdict = $analysis->verdict;

        $emoji = match ($verdict) {
            Verdict::Platinum->value => "\xF0\x9F\x92\x8E",
            Verdict::Good->value => "\xE2\x9C\x85",
            default => "\xE2\x84\xB9\xEF\xB8\x8F",
        };

        $marginPercent = $comparison['margin_percent'] ?? 0;
        $profitUah = $comparison['profit_uah'] ?? 0;
        $marketPrice = $comparison['market_price_uah'] ?? 0;
        $coinType = $ai['coin_type'] ?? 'Unknown';

        return <<<MSG
        {$emoji} <b>Монета найдена! Маржа: +{$marginPercent}%</b>

        <b>Монета:</b> {$coinType}
        <b>Цена на OLX:</b> {$ad->price} грн
        <b>Рынок цена:</b> {$marketPrice} грн
        <b>Маржа:</b> +{$marginPercent}%
        <b>Прибыль:</b> {$profitUah} грн
        <b>Риск:</b> {$analysis->risk_score}/100

        <a href="{$this->sanitizeUrl($ad->url)}">Посмотреть на OLX</a>
        MSG;
    }
}
