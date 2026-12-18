<?php

namespace App\Support;

/** Turns water hardness (°dH) into a hardness range and product recommendations. */
class WaterAdvice
{
    /** Hardness ranges of the German Wasch- und Reinigungsmittelgesetz. */
    public static function range(float $dh): array
    {
        return match (true) {
            $dh < 8.4 => ['key' => 'weich', 'de' => 'weich', 'en' => 'soft', 'mmol' => '< 1,5 mmol/l'],
            $dh <= 14 => ['key' => 'mittel', 'de' => 'mittel', 'en' => 'medium', 'mmol' => '1,5–2,5 mmol/l'],
            default => ['key' => 'hart', 'de' => 'hart', 'en' => 'hard', 'mmol' => '> 2,5 mmol/l'],
        };
    }

    /** @return list<array{title_de:string,title_en:string,text_de:string,text_en:string,href:string}> */
    public static function recommendations(float $dh, ?float $nitrate = null): array
    {
        $r = [];
        if ($dh > 14) {
            $r[] = ['title_de' => 'Enthärtungsanlage für das ganze Haus', 'title_en' => 'Whole-house water softener',
                'text_de' => 'Bei hartem Wasser schützt eine Enthärtungsanlage Leitungen, Boiler und Geräte vor Kalk.',
                'text_en' => 'With hard water a softener protects pipes, boilers and appliances from limescale.',
                'href' => '/suche?cat[]=water-softeners&cat[]=whole-house'];
        } elseif ($dh > 8.4) {
            $r[] = ['title_de' => 'Kalkschutz nach Bedarf', 'title_en' => 'Limescale protection if needed',
                'text_de' => 'Mittelhartes Wasser: Eine Enthärtung lohnt sich vor allem bei Durchlauferhitzern, Wärmepumpen und Kaffeemaschinen.',
                'text_en' => 'Medium-hard water: softening mainly pays off for instant water heaters, heat pumps and coffee machines.',
                'href' => '/suche?cat[]=water-softeners&cat[]=whole-house'];
        }
        $r[] = ['title_de' => 'Umkehrosmose für Trinkwasser', 'title_en' => 'Reverse osmosis for drinking water',
            'text_de' => 'Entfernt Kalk, Nitrat, Rückstände und Mikroplastik direkt am Wasserhahn in der Küche.',
            'text_en' => 'Removes limescale, nitrate, residues and microplastics right at the kitchen tap.',
            'href' => '/suche?cat=under-sink-ro'];
        if ($nitrate !== null && $nitrate > 25) {
            $r[] = ['title_de' => 'Erhöhter Nitratwert', 'title_en' => 'Elevated nitrate',
                'text_de' => 'Über 25 mg/l (Grenzwert 50 mg/l): Für Babynahrung empfiehlt sich Umkehrosmose, Aktivkohle allein entfernt kein Nitrat.',
                'text_en' => 'Above 25 mg/l (limit 50 mg/l): reverse osmosis is advisable for baby food, activated carbon alone does not remove nitrate.',
                'href' => '/suche?cat=under-sink-ro'];
        }
        if ($dh <= 8.4) {
            $r[] = ['title_de' => 'Aktivkohle-Trinkwasserfilter', 'title_en' => 'Activated carbon drinking filter',
                'text_de' => 'Bei weichem Wasser reicht oft ein Aktivkohlefilter gegen Geschmack, Chlor und Rückstände.',
                'text_en' => 'With soft water an activated carbon filter is often enough against taste, chlorine and residues.',
                'href' => '/suche?cat=drinking-water-filters'];
        }

        return $r;
    }
}
