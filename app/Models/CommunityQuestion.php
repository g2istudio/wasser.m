<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A visitor's question on /community. Public once the admin approved it. */
class CommunityQuestion extends Model
{
    public const STATUS_LABELS = ['pending' => 'Neu', 'approved' => 'Veröffentlicht', 'rejected' => 'Abgelehnt'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (self $q) {
            $base = Str::limit(Str::slug($q->title, '-', $q->locale ?: 'de'), 80, '') ?: 'frage';
            $q->slug = $base;
            for ($n = 2; self::where('slug', $q->slug)->exists(); $n++) {
                $q->slug = $base.'-'.$n;
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(CommunityAnswer::class)->orderByDesc('editorial')->orderBy('id');
    }

    public function publicAnswers(): HasMany
    {
        return $this->answers()->where('status', 'approved');
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', 'approved');
    }

    public function path(): string
    {
        return '/community/fragen/'.$this->slug;
    }
}
