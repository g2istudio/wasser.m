<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Review extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified' => 'boolean', 'scores' => 'array', 'pros' => 'array', 'cons' => 'array', 'photos' => 'array', 'brand_reply_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(ReviewVote::class);
    }

    /** @return list<string> public URLs of the uploaded photos */
    public function photoUrls(): array
    {
        return array_values(array_map(fn ($p) => '/storage/'.ltrim($p, '/'), $this->photos ?? []));
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', 'approved');
    }
}
