<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReplacementFilter extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'float', 'lifetime_months' => 'float'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Cost per year of keeping this filter replaced on schedule. */
    public function costPerYear(): ?float
    {
        return $this->price !== null && $this->lifetime_months > 0 ? $this->price * 12 / $this->lifetime_months : null;
    }

    protected static function booted(): void
    {
        static::saved(fn () => Product::flushCatalogCache());
        static::deleted(fn () => Product::flushCatalogCache());
    }
}
