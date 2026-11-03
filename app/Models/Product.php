<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'description',
        'price',
        'stock',
        'image',
        'specifications',
        'is_featured',
        'status',
        'is_archived',
        'archived_at',
        'is_out_of_market',
        'out_of_market_at',
    ];

    protected function casts(): array
    {
        return [
            'specifications' => 'array',
            'is_featured' => 'boolean',
            'is_archived' => 'boolean',
            'archived_at' => 'datetime',
            'is_out_of_market' => 'boolean',
            'out_of_market_at' => 'datetime',
        ];
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Scope: only active (non-archived) products.
     */
    public function scopeActive($query)
    {
        return $query->where('is_archived', false);
    }

    /**
     * Scope: only archived products.
     */
    public function scopeArchived($query)
    {
        return $query->where('is_archived', true);
    }

    /**
     * Scope: products currently available in the market.
     */
    public function scopeInMarket($query)
    {
        return $query->where('is_out_of_market', false);
    }

    /**
     * Scope: products no longer in the market (discontinued).
     */
    public function scopeOutOfMarket($query)
    {
        return $query->where('is_out_of_market', true);
    }

    /**
     * Scope: public storefront visibility (active & in market).
     */
    public function scopeStorefront($query)
    {
        return $query->where('is_archived', false)->where('is_out_of_market', false);
    }

    protected static function booted(): void
    {
        static::saved(fn () => \App\Http\Controllers\SitemapController::clearCache());
        static::deleted(fn () => \App\Http\Controllers\SitemapController::clearCache());
    }
}
