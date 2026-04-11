<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CoinAnalysis extends Model
{
    use HasFactory;

    protected $table = 'coin_analyses';

    protected $fillable = [
        'olx_ad_id', 'base_score', 'score_breakdown', 'ai_analysis', 'price_comparison', 'prices',
        'verdict', 'margin_percent', 'profit_uah', 'risk_score',
        'status', 'is_fresh_deal', 'analyzed_at',
    ];

    protected function casts(): array
    {
        return [
            'score_breakdown' => 'array',
            'ai_analysis' => 'array',
            'price_comparison' => 'array',
            'prices' => 'array',
            'is_fresh_deal' => 'boolean',
            'analyzed_at' => 'datetime',
            'margin_percent' => 'decimal:2',
        ];
    }

    public function olxAd(): BelongsTo
    {
        return $this->belongsTo(OlxAd::class, 'olx_ad_id');
    }

    public function priceSources(): HasMany
    {
        return $this->hasMany(PriceSource::class, 'coin_analysis_id');
    }
}
