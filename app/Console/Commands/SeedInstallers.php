<?php

namespace App\Console\Commands;

use App\Models\Installer;
use Illuminate\Console\Command;

/** The three demo profiles of the old static /professionals page. */
class SeedInstallers extends Command
{
    protected $signature = 'wasser:seed-installers';

    protected $description = 'Create the sample installer profiles if missing';

    public function handle(): int
    {
        $profiles = [
            ['slug' => 'rhein-main', 'name' => 'Rhein-Main Sanitär & Wassertechnik', 'type' => 'Meisterbetrieb · Sanitär & Wasser', 'city' => 'Frankfurt am Main', 'region' => 'Hessen', 'plz_prefixes' => ['60', '61', '63', '65'], 'area' => 'Frankfurt, Offenbach, Wiesbaden', 'radius_km' => 45, 'specialties' => ['Umkehrosmose', 'Wasserfilter', 'Wasseranalyse'], 'image' => '/assets/professionals/rhein-main.svg', 'hours' => 'Mo–Fr · 08:00–18:00', 'rating' => 4.9,
                'about' => 'Das Musterprofil zeigt einen regionalen Sanitärbetrieb für Einbau, Wartung und Fehlerdiagnose von Trinkwasserfiltern und Umkehrosmoseanlagen in Küchen und kleinen Gewerbeeinheiten.',
                'services' => [['name' => 'Montage Untertisch-Wasserfilter', 'price' => 'ab 149 €'], ['name' => 'Umkehrosmoseanlage installieren', 'price' => 'ab 249 €'], ['name' => 'Filterwechsel & Wartung', 'price' => 'ab 89 €'], ['name' => 'Wasseranalyse vor Ort', 'price' => 'ab 69 €']],
                'price_note' => 'Richtpreise inkl. MwSt., Material und Anfahrt nach Aufwand.'],
            ['slug' => 'elbe', 'name' => 'Elbe WasserService', 'type' => 'Mobiler Kundendienst', 'city' => 'Hamburg', 'region' => 'Hamburg & Schleswig-Holstein', 'plz_prefixes' => ['20', '21', '22', '23', '24', '25'], 'area' => 'Hamburg, Norderstedt, Lübeck', 'radius_km' => 60, 'specialties' => ['Direct-Flow-RO', 'Hygieneservice', 'Wartung'], 'image' => '/assets/professionals/elbe.svg', 'hours' => 'Mo–Sa · 07:30–19:00', 'rating' => 4.8,
                'about' => 'Dieses Musterprofil steht für einen mobilen Kundendienst, der Beratung, Installation, Hygienespülung und regelmäßige Wartung von Wasseraufbereitungssystemen anbietet.',
                'services' => [['name' => 'Trinkwasserfilter-Beratung', 'price' => 'ab 49 €'], ['name' => 'Direct-Flow-RO Montage', 'price' => 'ab 289 €'], ['name' => 'Hygienespülung & Desinfektion', 'price' => 'ab 119 €'], ['name' => 'Jährlicher Wartungsservice', 'price' => 'ab 139 €']],
                'price_note' => 'Richtpreise inkl. MwSt., Ersatzteile werden separat berechnet.'],
            ['slug' => 'isartal', 'name' => 'Isartal Haustechnik', 'type' => 'Haustechnik & Enthärtung', 'city' => 'München', 'region' => 'Bayern', 'plz_prefixes' => ['80', '81', '82', '85'], 'area' => 'München, Dachau, Freising, Starnberg', 'radius_km' => 50, 'specialties' => ['Enthärtung', 'Hauswasserfilter', 'Umkehrosmose'], 'image' => '/assets/professionals/isartal.svg', 'hours' => 'Mo–Fr · 07:00–17:00', 'rating' => 5.0,
                'about' => 'Das Musterprofil demonstriert einen Haustechnikbetrieb für zentrale Enthärtungsanlagen, Hauswasserfilter und Umkehrosmosesysteme einschließlich Armatur und Inbetriebnahme.',
                'services' => [['name' => 'Enthärtungsanlage einbauen', 'price' => 'ab 590 €'], ['name' => 'Hauswasserfilter erneuern', 'price' => 'ab 179 €'], ['name' => 'RO-System mit Armatur', 'price' => 'ab 329 €'], ['name' => 'Fehlerdiagnose vor Ort', 'price' => 'ab 79 €']],
                'price_note' => 'Richtpreise inkl. MwSt.; verbindliches Angebot nach Besichtigung.'],
        ];
        $n = 0;
        foreach ($profiles as $p) {
            $i = Installer::firstOrCreate(['slug' => $p['slug']], $p + ['sample' => true, 'status' => 'published', 'reviews_count' => 1]);
            $n += $i->wasRecentlyCreated ? 1 : 0;
        }
        $this->info("Sample installers created: {$n}");

        return self::SUCCESS;
    }
}
