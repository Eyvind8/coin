<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceSource extends Model
{
    protected $table = 'price_sources';

    protected $fillable = [
        'coin_analysis_id', 'platform', 'title', 'price',
        'currency', 'url', 'raw_data', 'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
            'fetched_at' => 'datetime',
            'price' => 'decimal:2',
        ];
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(CoinAnalysis::class, 'coin_analysis_id');
    }
}
