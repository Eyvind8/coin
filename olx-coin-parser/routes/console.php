<?php

use App\Models\CoinAnalysis;
use App\Models\OlxAd;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::command('olx:parse --query=монеты --limit=30 --analyze')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onFailure(fn () => \Log::error('Parse command failed'))
    ->onSuccess(fn () => \Log::info('Parse completed successfully'));

// Оголошення старше 90 днів — неактуальні, видаляємо разом з аналізами (CASCADE)
Schedule::call(function () {
    $deleted = OlxAd::where('created_at', '<', now()->subDays(90))->delete();
    \Log::info("Cleanup: removed {$deleted} old ads (90d+)");
})->daily()->description('Cleanup ads older than 90 days');

// SKIP/PASS аналізи — нецікаві, тримаємо 14 днів
Schedule::call(function () {
    $deleted = CoinAnalysis::whereIn('verdict', ['SKIP', 'PASS'])
        ->where('created_at', '<', now()->subDays(14))
        ->delete();
    \Log::info("Cleanup: removed {$deleted} SKIP/PASS analyses (14d+)");
})->daily()->description('Cleanup SKIP/PASS analyses older than 14 days');

// OK аналізи — тримаємо 30 днів
Schedule::call(function () {
    $deleted = CoinAnalysis::where('verdict', 'OK')
        ->where('created_at', '<', now()->subDays(30))
        ->delete();
    \Log::info("Cleanup: removed {$deleted} OK analyses (30d+)");
})->daily()->description('Cleanup OK analyses older than 30 days');

// Failed jobs — тримаємо 7 днів
Schedule::call(function () {
    $deleted = DB::table('failed_jobs')
        ->where('failed_at', '<', now()->subDays(7))
        ->delete();
    \Log::info("Cleanup: removed {$deleted} failed jobs (7d+)");
})->daily()->description('Cleanup failed jobs older than 7 days');
