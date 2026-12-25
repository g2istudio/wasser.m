<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** A user's request to represent a brand; approved requests open the brand in /brand-portal. */
class BrandMember extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', 'approved')->whereNotNull('brand_id');
    }

    /** The request form of the registration page and the dashboard: an existing brand or a new name. */
    public static function request(User $user, array $data): self
    {
        $brand = ! empty($data['brand_id']) ? Brand::public()->find($data['brand_id']) : null;
        $member = self::create([
            'user_id' => $user->id,
            'brand_id' => $brand?->id,
            'brand_name' => $brand?->name ?? \App\Support\BrandText::clean((string) ($data['new_brand'] ?? '')),
            'website' => $data['brand_website'] ?? null, // only asked for when the catalogue has none
            'role' => \App\Support\BrandText::clean($data['role'] ?? null),
            'message' => \App\Support\BrandText::clean($data['message'] ?? null),
        ]);
        self::mail(config('wasser.admin_email'), 'Neue Anfrage für ein Markenkonto: '.$member->brand_name,
            $user->name.' <'.$user->email.'> möchte die Marke „'.$member->brand_name."“ verwalten.\n\nPrüfen: ".url('/admin/brand-members'));

        return $member;
    }

    /** Opens the brand; a brand that is not in the catalogue yet is created (public once it has a published product). */
    public function approve(?User $by = null): void
    {
        if (! $this->brand_id) {
            $slug = Str::slug($this->brand_name) ?: 'brand-'.$this->id;
            $brand = Brand::where('slug', $slug)->first()
                ?? Brand::create(['slug' => $slug, 'name' => $this->brand_name, 'website' => $this->website, 'extra' => ['created_by' => 'brand-portal']]);
            $this->brand_id = $brand->id;
        }
        $this->fill(['status' => 'approved', 'decided_at' => now(), 'decided_by' => $by?->id])->save();
        // the admin checked the person; without this a lost confirmation mail would lock the account out
        if (! $this->user->hasVerifiedEmail()) {
            $this->user->markEmailAsVerified();
        }
        self::mail($this->user->email, 'WASSER.MARKET: Ihr Markenkonto ist freigeschaltet / your brand account is active',
            "Guten Tag {$this->user->name},\n\nSie können „{$this->brand->name}“ jetzt verwalten: ".url('/brand-portal')
            ."\n\nHello {$this->user->name},\n\nyou can now manage “{$this->brand->name}”: ".url('/brand-portal')."\n\nWASSER.MARKET");
    }

    public function reject(?User $by = null): void
    {
        $this->update(['status' => 'rejected', 'decided_at' => now(), 'decided_by' => $by?->id]);
    }

    /** Mail is a courtesy here: a broken mail server must not stop the request or the approval. */
    private static function mail(?string $to, string $subject, string $text): void
    {
        if (! $to) {
            return;
        }
        try {
            Mail::raw($text, fn ($m) => $m->to($to)->subject($subject));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
