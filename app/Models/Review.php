<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A review written on our site, or (source_url is set) one published elsewhere, in its
 * original wording, in our full English translation (translated_body) or, where both are empty, as our summary. External ones count in the product's
 * rating if they have stars, but never as verified, and their photos stay on the private disk until the review is approved and the author gave permission.
 */
class Review extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified' => 'boolean', 'scores' => 'array', 'pros' => 'array', 'cons' => 'array', 'photos' => 'array', 'brand_reply_at' => 'datetime',
            'source_date' => 'date', 'source_photos' => 'array', 'photo_permission' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn (Review $r) => $r->isExternal() ? $r->placeSourcePhotos() : null);
        static::saved(function (Review $r) {
            if ($r->wasChanged(['status', 'rating', 'product_id']) || ($r->wasRecentlyCreated && $r->status === 'approved')) {
                Product::whereKey(array_filter([$r->product_id, $r->getOriginal('product_id')]))->get()->each->refreshRating();
            }
        });
        static::deleted(function (Review $r) {
            $r->product?->refreshRating();
            if ($r->isExternal()) {
                Storage::disk('public')->delete($r->photos ?? []);
                Storage::disk('local')->delete($r->sourcePhotoPaths());
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(ReviewVote::class);
    }

    public function isExternal(): bool
    {
        return $this->source_url !== null;
    }

    /** @return array<string, ?string> what visitors read of an external review; "translated_from" is set for our translation */
    public function publicWording(): array
    {
        return $this->translated_body
            ? ['title' => $this->translated_title, 'original' => $this->translated_body, 'locale' => 'en', 'translated_from' => $this->original_locale]
            : ['title' => $this->original_body ? $this->title : null, 'original' => $this->original_body, 'locale' => $this->original_locale, 'translated_from' => null];
    }

    /** @return list<string> public URLs of the uploaded photos */
    public function photoUrls(): array
    {
        return array_values(array_map(fn ($p) => '/storage/'.ltrim($p, '/'), $this->photos ?? []));
    }

    /** @return list<string> the loaded photos of an external review on the private disk */
    public function sourcePhotoPaths(): array
    {
        return array_values(array_filter(array_column($this->source_photos ?? [], 'path')));
    }

    /** @return list<string> addresses that only open for a signed-in admin */
    public function sourcePhotoUrls(): array
    {
        return array_map(fn (int $n) => route('filament.admin.review-photo', [$this, $n]), array_keys($this->sourcePhotoPaths()));
    }

    /** Stars as text; some sources show none. */
    public function stars(): ?string
    {
        return $this->rating ? str_repeat('★', $this->rating).str_repeat('☆', 5 - $this->rating) : null;
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', 'approved');
    }

    /** Written on our site, not summarised from another one. */
    public function scopeOwn(Builder $q): Builder
    {
        return $q->whereNull('source_url');
    }

    private function placeSourcePhotos(): void
    {
        $public = Storage::disk('public');
        $photos = [];
        if ($this->status === 'approved' && $this->photo_permission) {
            foreach ($this->sourcePhotoPaths() as $path) {
                $target = 'reviews/external/'.basename($path);
                if ($public->exists($target) || $public->put($target, (string) Storage::disk('local')->get($path))) {
                    $photos[] = $target;
                }
            }
        }
        $public->delete(array_diff($this->photos ?? [], $photos));
        $this->photos = $photos ?: null;
    }
}
