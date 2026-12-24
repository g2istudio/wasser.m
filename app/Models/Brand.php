<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Brand extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['extra' => 'array', 'service' => 'array', 'rating' => 'float', 'founded' => 'integer', 'portal_edited_at' => 'datetime'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(BrandMember::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(BrandContact::class);
    }

    public function filterOffers(): HasMany
    {
        return $this->hasMany(FilterOffer::class);
    }

    /** Brands of an unapproved discovery batch (or declined ones) stay off the public site. */
    public function scopePublic($query)
    {
        return $query->whereNull('discovery_status');
    }

    public function page(): MorphOne
    {
        return $this->morphOne(Page::class, 'pageable');
    }

    public function description(string $locale = 'de'): ?string
    {
        return $locale === 'en' ? ($this->description_en ?: $this->description_de) : ($this->description_de ?: $this->description_en);
    }

    public function logoUrl(): ?string
    {
        return asset_url($this->logo);
    }

    /** Same shape as the legacy data/brands.json. */
    public function toLegacyArray(): array
    {
        return array_merge($this->extra ?? [], [
            'slug' => $this->slug,
            'name' => $this->name,
            'country' => $this->country,
            'founded' => $this->founded,
            'website' => $this->website,
            'group' => $this->group,
            'description_de' => $this->description_de,
            'description_en' => $this->description_en,
            'products_count' => $this->products_count ?? $this->products()->published()->count(),
            'rating' => $this->rating,
            'logo' => $this->logo,
        ]);
    }

    protected static function booted(): void
    {
        static::saved(fn () => Product::flushCatalogCache());
        static::deleted(fn () => Product::flushCatalogCache());
    }
}
