<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'key',
        'value',
        'type',
        'group',
    ];

    protected const CACHE_PREFIX = 'laptech_setting_';
    protected const CACHE_TTL = 86400; // 24 hours

    /**
     * Get a setting by key with optional default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::remember(self::CACHE_PREFIX . $key, self::CACHE_TTL, function () use ($key, $default) {
            $setting = static::where('key', $key)->first();
            if (! $setting) {
                return $default;
            }

            return static::castValue($setting->value, $setting->type);
        });
    }

    /**
     * Set a setting key/value.
     */
    public static function set(string $key, mixed $value, ?string $type = null, string $group = 'general'): static
    {
        $type = $type ?? (is_bool($value) ? 'boolean' : (is_array($value) ? 'json' : (is_numeric($value) ? 'numeric' : 'string')));
        $rawValue = is_array($value) || is_object($value) ? json_encode($value) : (string) $value;

        $setting = static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $rawValue,
                'type' => $type,
                'group' => $group,
            ]
        );

        Cache::forget(self::CACHE_PREFIX . $key);
        Cache::forget(self::CACHE_PREFIX . 'public_props');

        return $setting;
    }

    /**
     * Cast stored raw value according to type.
     */
    protected static function castValue(?string $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'boolean', 'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer', 'int' => (int) $value,
            'numeric', 'float' => (float) $value,
            'json', 'array' => json_decode($value, true),
            default => $value,
        };
    }

    /**
     * Get settings that should be exposed publicly to the frontend.
     */
    public static function getPublicSettings(): array
    {
        return Cache::remember(self::CACHE_PREFIX . 'public_props', self::CACHE_TTL, function () {
            return [
                'currency' => static::get('currency', 'KES'),
                'logo_url' => static::get('logo_url', '/images/logo.png'),
            ];
        });
    }

    /**
     * Clear all cached settings.
     */
    public static function clearCache(): void
    {
        Cache::flush();
    }
}
