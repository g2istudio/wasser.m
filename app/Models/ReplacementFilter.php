<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A replacement filter, consumable (salt, resin cleaner) or spare part of a product. */
class ReplacementFilter extends Model
{
    public const KIND_FILTER = 'filter';
    public const KIND_PART = 'part';

    /** German type => English */
    public const TYPES = [
        'Sedimentfilter' => 'Sediment filter', 'Aktivkohle' => 'Activated carbon', 'Kombifilter' => 'Combined filter',
        'RO-Membran' => 'RO membrane', 'Ultrafiltration' => 'Ultrafiltration', 'Mineralisierung' => 'Remineralisation',
        'Kalkschutz' => 'Scale protection', 'Duschfilter' => 'Shower filter', 'Filterset' => 'Filter set', 'UV-Lampe' => 'UV lamp',
        'Salz' => 'Salt', 'Ionenaustauscherharz' => 'Ion exchange resin', 'Harzreiniger' => 'Resin cleaner',
        'Durchflussbegrenzer' => 'Flow restrictor', 'Wasserhahn' => 'Tap', 'Tank' => 'Tank', 'Dichtung' => 'Seal',
        'Netzteil' => 'Power supply', 'Pumpe' => 'Pump', 'Schlüssel' => 'Wrench', 'Ventil' => 'Valve', 'Gehäuse' => 'Housing',
        'Abtropfschale' => 'Drip tray', 'Kanne' => 'Jug', 'Reinigung' => 'Cleaning', 'Anschluss' => 'Connection',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'float', 'lifetime_months' => 'float', 'lifetime_min_months' => 'float', 'pack_size' => 'integer',
            'counts' => 'boolean', 'visible' => 'boolean', 'checked_at' => 'date'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function currencyCode(): string
    {
        $code = strtoupper(trim((string) $this->currency));

        return in_array($code, ['', '€'], true) ? 'EUR' : $code;
    }

    /** Cost per year of keeping this filter replaced on schedule. */
    public function costPerYear(bool $shortest = false): ?float
    {
        $months = $shortest && $this->lifetime_min_months > 0 ? $this->lifetime_min_months : $this->lifetime_months;

        return $this->price !== null && $months > 0 ? $this->price / max(1, (int) $this->pack_size) * 12 / $months : null;
    }

    /** Part of the regular yearly cost: not an alternative, a set of the same filters or a spare part. */
    public function isCounted(): bool
    {
        return $this->counts !== false && ($this->kind ?? self::KIND_FILTER) === self::KIND_FILTER && $this->filter_type !== 'Salz';
    }

    /** "6–12 Monate", "3 Jahre"; null when the manufacturer names no interval. */
    public function interval(string $locale = 'de'): ?string
    {
        if (! ($this->lifetime_months > 0)) {
            return null;
        }
        $en = $locale === 'en';
        [$from, $to] = [$this->lifetime_min_months, $this->lifetime_months];
        $years = $to >= 24 && fmod($to, 12) == 0 && (! $from || fmod($from, 12) == 0);
        $num = fn (float $n) => rtrim(rtrim(number_format($years ? $n / 12 : $n, 1, $en ? '.' : ',', ''), '0'), $en ? '.' : ',');
        $one = ! $from && ! $years && $to == 1.0;
        $unit = $years ? ($en ? 'years' : 'Jahre') : ($en ? ($one ? 'month' : 'months') : ($one ? 'Monat' : 'Monate'));

        return ($from && $from < $to ? $num($from).'–' : '').$num($to).' '.$unit;
    }

    public function priceLabel(): ?string
    {
        return $this->price === null ? null : number_format($this->price, 2, ',', '.').' '.Product::currencySymbol($this->currency);
    }

    /** Only photos on our own server: visitors make no requests to foreign shops (wasser:localize-images loads them). */
    public function imageUrl(): ?string
    {
        return preg_match('#^(storage|assets)/#', (string) $this->image) ? asset_url($this->image) : null;
    }

    /** Links end up in href attributes: http(s) only. */
    public function buyUrl(): ?string
    {
        return preg_match('#^https?://#i', (string) $this->source_url) ? $this->source_url : null;
    }

    protected static function booted(): void
    {
        $changed = function (ReplacementFilter $f) {
            Product::flushCatalogCache();
            // the list of questions to the manufacturer follows the filters
            if ($product = Product::find($f->product_id)) {
                \App\Support\MissingData::refresh($product);
            }
        };
        static::saved($changed);
        static::deleted($changed);
    }
}
