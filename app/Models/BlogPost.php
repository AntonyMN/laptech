<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlogPost extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'blog_category_id',
        'title',
        'slug',
        'excerpt',
        'content',
        'featured_image',
        'is_published',
        'published_at',
        'auto_publish_at',
        'auto_publish_cancelled',
        'ai_generated',
        'source_url',
        'generation_meta',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'auto_publish_cancelled' => 'boolean',
        'ai_generated' => 'boolean',
        'published_at' => 'datetime',
        'auto_publish_at' => 'datetime',
        'generation_meta' => 'array',
    ];

    public function scopePendingAutoPublish($query)
    {
        return $query->where('is_published', false)
            ->where('auto_publish_cancelled', false)
            ->whereNotNull('auto_publish_at');
    }

    public function category()
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    protected static function booted(): void
    {
        static::saved(fn () => \App\Http\Controllers\SitemapController::clearCache());
        static::deleted(fn () => \App\Http\Controllers\SitemapController::clearCache());
    }
}
