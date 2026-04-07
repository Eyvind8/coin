<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OlxAd extends Model
{
    use HasFactory;
    protected $table = 'olx_ads';

    protected $fillable = [
        'olx_id', 'title', 'price', 'currency', 'description', 'raw_data',
        'url', 'photos_count', 'category', 'seller_id', 'seller_name',
        'seller_ads_count', 'seller_rating', 'status',
        'published_at', 'first_seen_at', 'last_updated_at', 'removed_at',
    ];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
            'published_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_updated_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(CoinAnalysis::class, 'olx_ad_id')->latest();
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(CoinAnalysis::class, 'olx_ad_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeCoins($query)
    {
        return $query->where('category', 'coins')
            ->orWhere('title', 'like', '%монет%');
    }

    public function sellerProfile(): BelongsTo
    {
        return $this->belongsTo(SellerProfile::class, 'seller_id', 'seller_id');
    }

    public function scopeUnanalyzed($query)
    {
        return $query->whereDoesntHave('analyses');
    }
}
