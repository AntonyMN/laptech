<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;


class Service extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'features',
        'icon',
        'image',
        'is_featured',
        'service_category_id'
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'is_featured' => 'boolean',
        ];
    }

    public function category()
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    protected static function booted(): void
    {
        static::saved(fn () => \App\Http\Controllers\SitemapController::clearCache());
        static::deleted(fn () => \App\Http\Controllers\SitemapController::clearCache());
    }
}


