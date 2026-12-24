<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Product;

/** Search result descriptions for the English pages, written from the data unless the summary is translated. */
class EnglishText
{
    public static function product(Product $p): string
    {
        if ($p->englishSummary()) {
            return \Illuminate\Support\Str::limit($p->englishSummary(), 300);
        }
        $card = $p->compareCard();
        $facts = [];
        if ($p->price) {
            $facts[] = 'price '.$p->money($p->price);
        }
        // values are free text and partly German: only plain numbers with units are used
        if (preg_match('/^[\d.,\s\-–]+(?:GPD|l\/min|m³\/h|l\/h)$/iu', trim((string) ($card['flow'] ?? '')))) {
            $facts[] = 'capacity '.trim($card['flow']);
        }
        if (is_numeric($card['stages'] ?? null)) {
            $facts[] = $card['stages'].' filter stages';
        }
        $category = $p->category?->name_en;

        return $p->fullName().($category ? ' ('.$category.')' : '').': '.($facts ? implode(', ', $facts).'. ' : '')
            .'Technical data, replacement filters, running costs and comparable devices.';
    }

    public static function brand(Brand $b): string
    {
        $n = $b->products()->published()->count();

        // many imported brands carry the German text in the English field
        $en = preg_match('/[äöüß]|\b(?:und|für|mit|von|der|die|das)\b/iu', (string) $b->description_en) ? null : $b->description_en;

        return $en ?: $b->name.': '.$n.' water treatment '.($n === 1 ? 'system' : 'systems').' with technical data, prices and comparisons from the WASSER.MARKET database.';
    }
}
