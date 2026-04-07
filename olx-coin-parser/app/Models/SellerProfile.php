<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SellerProfile extends Model
{
    use HasFactory;
    protected $table = 'seller_profiles';

    protected $fillable = [
        'seller_id', 'seller_name', 'seller_rating',
        'olx_ads_count', 'db_ads_count', 'analyzed_count',
        'skip_count', 'pass_count', 'ok_count', 'good_count', 'gold_count',
        'avg_base_score', 'is_dealer', 'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'is_dealer' => 'boolean',
            'last_seen_at' => 'datetime',
            'avg_base_score' => 'float',
        ];
    }

    public function ads(): HasMany
    {
        return $this->hasMany(OlxAd::class, 'seller_id', 'seller_id');
    }
}
