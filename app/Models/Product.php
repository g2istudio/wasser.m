<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Product extends Model
{
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_REVIEW = 'review';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'extra' => 'array',
            'featured' => 'boolean',
            'price' => 'float',
            'rating' => 'float',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function page(): MorphOne
    {
        return $this->morphOne(Page::class, 'pageable');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_PUBLISHED);
    }

    public function fullName(): string
    {
        return str_starts_with(mb_strtolower($this->name), mb_strtolower($this->brand_name))
            ? $this->name
            : trim($this->brand_name.' '.$this->name);
    }

    public function imageUrl(): ?string
    {
        return asset_url($this->image);
    }

    public function url(): string
    {
        return url('products/'.$this->slug);
    }

    /** Same shape as the legacy data/products.json, which assets/app.js reads. */
    public function toLegacyArray(): array
    {
        return array_filter(array_merge($this->extra ?? [], [
            'id' => $this->legacy_id ?: $this->slug,
            'slug' => $this->slug,
            'brand' => $this->brand_name,
            'brandSlug' => $this->brand?->slug,
            'name' => $this->name,
            'category' => $this->category_label,
            'price' => $this->price,
            'currency' => $this->currency,
            'rating' => $this->rating,
            'reviews' => $this->reviews_count,
            'image' => $this->image,
            'featured' => $this->featured ?: null,
            'summary' => $this->summary,
            'specs' => $this->specs,
            'source' => $this->source_url,
        ]), fn ($v) => $v !== null);
    }
}
