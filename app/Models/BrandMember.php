<?php

namespace App\Models;

use App\Support\CompanyDomain;
use App\Support\EmailCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Once;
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

    /** Product cards and lists show whether the brand is verified. */
    protected static function booted(): void
    {
        $refresh = function () {
            Once::flush();
            Product::flushCatalogCache();
        };
        static::saved($refresh);
        static::deleted($refresh);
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
            'phone' => \App\Support\BrandText::clean($data['phone'] ?? null),
            'message' => \App\Support\BrandText::clean($data['message'] ?? null),
        ]);
        if (! $member->awaitsCode()) {
            $member->submit();
        }

        return $member;
    }

    /** The request reaches the admin: at once, or after the code from the mail when the site can send mail. */
    public function submit(): void
    {
        $owners = $this->owners();
        self::mail(config('wasser.admin_email'), ($owners->isEmpty() ? 'Neue Anfrage für ein Markenkonto: ' : 'Streitfall, die Marke hat schon ein Konto: ').$this->brand_name,
            $this->user->name.' <'.$this->user->email.'>'.($this->phone ? ', Tel. '.$this->phone : '').' möchte die Marke „'.$this->brand_name."“ verwalten.\n"
            .($owners->isEmpty() ? '' : 'Bisher verwaltet von: '.$owners->map(fn (self $m) => $m->user->email)->implode(', ')."\n")
            ."\nPrüfen: ".url('/admin/brand-members'));
        foreach ($owners as $owner) {
            $contact = config('wasser.company.email');
            // who asked is not disclosed
            self::mail($owner->user->email, 'WASSER.MARKET: Weitere Anfrage für Ihre Marke / another request for your brand',
                "Guten Tag {$owner->user->name},\n\neine weitere Person möchte „{$this->brand_name}“ auf WASSER.MARKET verwalten. Wir prüfen die Anfrage, Ihr Zugang bleibt bis dahin unverändert. Wenn Sie davon nichts wissen, schreiben Sie uns: {$contact}"
                ."\n\nHello {$owner->user->name},\n\nanother person has asked to manage “{$this->brand_name}” on WASSER.MARKET. We are checking the request, your access stays as it is until then. If you do not know about it, write to us: {$contact}\n\nWASSER.MARKET");
        }
    }

    /** Waits for the code from the mail; such a request is not shown to the admin as new and cannot be approved. */
    public function awaitsCode(): bool
    {
        return $this->status === 'pending' && EmailCode::enabled() && ! $this->user?->hasVerifiedEmail();
    }

    /** Requests the admin has to decide about. */
    public function scopeSubmitted(Builder $q): Builder
    {
        return $q->where('status', 'pending')
            ->when(EmailCode::enabled(), fn ($q) => $q->whereHas('user', fn ($u) => $u->whereNotNull('email_verified_at')));
    }

    /** The requested brand, also when a listed or hidden one was entered as a new name: approval would open that one. */
    public function target(): ?Brand
    {
        return $this->brand ?? Brand::where('slug', Str::slug($this->brand_name) ?: '-')->first();
    }

    /** Domain the address is compared with. */
    public function host(): ?string
    {
        return CompanyDomain::host($this->target()?->website) ?? CompanyDomain::host($this->website);
    }

    /** @return Collection<int, self> approved accounts of other people for the same brand */
    public function owners(): Collection
    {
        $brand = $this->target();

        return $brand ? self::approved()->where('brand_id', $brand->id)->where('user_id', '!=', $this->user_id)->with('user')->get() : new Collection;
    }

    /** Somebody else manages the brand already. */
    public function isDispute(): bool
    {
        return $this->status === 'pending' && $this->owners()->isNotEmpty();
    }

    /** Opens the brand; a brand that is not in the catalogue yet is created (public once it has a published product). */
    public function approve(?User $by = null): void
    {
        if (! $this->brand_id) {
            $slug = Str::slug($this->brand_name) ?: 'brand-'.$this->id;
            $brand = Brand::where('slug', $slug)->first()
                ?? Brand::create(['slug' => $slug, 'name' => $this->brand_name, 'website' => $this->website, 'extra' => ['created_by' => 'brand-portal']]);
            $this->brand()->associate($brand);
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

    /** Hands the brand over: the accounts that managed it so far are locked. */
    public function takeOver(?User $by = null): void
    {
        $this->owners()->each->reject($by);
        $this->approve($by);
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
