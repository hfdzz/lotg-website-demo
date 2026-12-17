<?php

namespace App\Models;

use App\Services\LotgPublicCache;
use App\Support\LotgCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Edition extends Model
{
    protected $fillable = [
        'name',
        'code',
        'year_start',
        'year_end',
        'status',
        'is_active',
        'category',
    ];

    protected $attributes = ['category' => 'football'];

    protected $casts = [
        'id' => 'integer',
        'year_start' => 'integer',
        'year_end' => 'integer',
        'is_active' => 'boolean',
        'category' => LotgCategory::class,
    ];

    public function laws(): HasMany
    {
        return $this->hasMany(Law::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function featureVisibilities(): HasMany
    {
        return $this->hasMany(FeatureVisibility::class);
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        if (is_numeric($value)) {
            return $this->whereKey($value)->first();
        }

        return $this->newQuery()->where('code', (string) $value)->first();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function scopeForCategory(Builder $query, LotgCategory $category): Builder
    {
        return $query->where('category', $category->value);
    }

    public static function current(?LotgCategory $category = null): ?self
    {
        return app(LotgPublicCache::class)->activeEdition($category);
    }
}
