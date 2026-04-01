<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$fetcher = new \App\Services\PriceComparison\NumistaFetcher(
    apiKey: config('services.numista.api_key')
);

$queries = [
    'USSR silver ruble 1924',
    'Soviet silver kopeks 1921',
    'Ukraine hryvnia silver coin',
];

foreach ($queries as $q) {
    echo "Query: {$q}\n";
    $results = $fetcher->search($q);
    echo "  Results: " . count($results) . "\n";
    foreach ($results as $r) {
        echo "  - {$r['title']} — \${$r['price_usd']}\n";
    }
    echo "\n";
}
