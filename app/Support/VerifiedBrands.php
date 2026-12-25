<?php

namespace App\Support;

use App\Models\BrandMember;

/** Brands with an approved account carry the mark "Verifizierte Marke". */
class VerifiedBrands
{
    /** Read once per request; BrandMember resets it when an approval changes. */
    public static function has(?int $brandId): bool
    {
        return $brandId !== null && isset(self::ids()[$brandId]);
    }

    /** @return array<int, int> brand id => position */
    public static function ids(): array
    {
        return once(fn () => BrandMember::approved()->pluck('brand_id')->unique()->flip()->all());
    }

    public static function badge(): string
    {
        return '<span class="verified-badge" data-de="✓ Verifizierte Marke" data-en="✓ Verified brand">✓ Verifizierte Marke</span>';
    }
}
