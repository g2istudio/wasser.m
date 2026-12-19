<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\OutreachMessage;
use App\Models\Product;

/** Finds the data a manufacturer could add and writes a factual data request. */
class OutreachComposer
{
    /** compare-card key => [German, English] question. */
    public const FIELDS = [
        'flow' => ['Leistung / Durchfluss (l/min oder GPD)', 'Capacity / flow rate (l/min or GPD)'],
        'stages' => ['Anzahl und Art der Filterstufen', 'Number and type of filter stages'],
        'membrane' => ['Membran bzw. Filtertechnologie', 'Membrane / filter technology'],
        'remin' => ['Remineralisierung (ja/nein, welche Mineralien)', 'Remineralisation (yes/no, which minerals)'],
        'noise' => ['Geräuschpegel in dB', 'Noise level in dB'],
        'power' => ['Stromverbrauch (W)', 'Power consumption (W)'],
        'warranty' => ['Garantiedauer', 'Warranty period'],
        'dimensions' => ['Abmessungen', 'Dimensions'],
        'installation' => ['Installationsart', 'Installation type'],
    ];

    /** @return array<string, list<string>> product name => missing items (in the given language) */
    public function missingFor(Brand $brand, string $locale = 'de'): array
    {
        $i = $locale === 'en' ? 1 : 0;
        $out = [];
        $products = Product::published()->where(fn ($q) => $q->where('brand_id', $brand->id)->orWhere('brand_name', $brand->name))
            ->with('replacementFilters')->orderBy('name')->get();
        foreach ($products as $p) {
            $card = $p->compareCard();
            $missing = [];
            foreach (self::FIELDS as $key => $labels) {
                $v = $card[$key] ?? null;
                if ($v === null || $v === '' || $v === '—' || $v === '-') {
                    $missing[] = $labels[$i];
                }
            }
            if ($p->replacementFilters->whereNotNull('price')->isEmpty()) {
                $missing[] = $locale === 'en' ? 'Replacement filters: model numbers, prices and service life' : 'Ersatzfilter: Artikelnummern, Preise und Standzeiten';
            }
            if ($p->certificates() === []) {
                $missing[] = $locale === 'en' ? 'Certificates (e.g. NSF/ANSI 42/53/58, DVGW) with certificate number' : 'Zertifikate (z. B. NSF/ANSI 42/53/58, DVGW) mit Zertifikatsnummer';
            }
            if ($p->labResults() === []) {
                $missing[] = $locale === 'en' ? 'Independent lab reports on contaminant reduction' : 'Unabhängige Laborberichte zur Schadstoffreduktion';
            }
            if ($missing) {
                $out[$p->fullName()] = $missing;
            }
        }

        return $out;
    }

    public function localeFor(Brand $brand): string
    {
        $host = (string) parse_url((string) $brand->website, PHP_URL_HOST);

        return preg_match('/\.(de|at|ch)$/', $host) || in_array(mb_strtolower((string) $brand->country), ['deutschland', 'germany', 'österreich', 'austria', 'schweiz', 'switzerland', 'de', 'at', 'ch'], true) ? 'de' : 'en';
    }

    public function draft(Brand $brand): ?OutreachMessage
    {
        if (! $brand->contact_email || $brand->outreach_opt_out) {
            return null;
        }
        $locale = $this->localeFor($brand);
        $missing = $this->missingFor($brand, $locale);
        if (! $missing) {
            return null;
        }
        $missing = array_slice($missing, 0, 12, true);
        $site = config('wasser.site_url');
        $list = collect($missing)->map(fn ($items, $name) => "• {$name}:\n".collect($items)->map(fn ($x) => "   – {$x}")->implode("\n"))->implode("\n\n");
        $sender = config('wasser.outreach.sender_name', 'Redaktion WASSER.MARKET');

        if ($locale === 'en') {
            $subject = "Product data request: {$brand->name} on WASSER.MARKET";
            $body = "Dear {$brand->name} team,\n\nWASSER.MARKET ({$site}) is an independent database for water filtration systems in Germany. Your products are listed with us and we want to present them completely and correctly. For the following models some information is still missing:\n\n{$list}\n\nWe would be grateful for a short reply with the data, data sheets or certificates (PDF attachments are welcome). We will name you as the source.\n\nThis is a one-time request for product information, not advertising. If you do not want to receive such requests, a short reply is enough.\n\nKind regards\n{$sender}\n{$site}";
        } else {
            $subject = "Anfrage Produktdaten: {$brand->name} auf WASSER.MARKET";
            $body = "Sehr geehrtes {$brand->name}-Team,\n\nWASSER.MARKET ({$site}) ist eine unabhängige Datenbank für Wasseraufbereitung. Ihre Produkte sind bei uns gelistet, und wir möchten sie vollständig und korrekt darstellen. Zu folgenden Modellen fehlen uns noch Angaben:\n\n{$list}\n\nÜber eine kurze Antwort mit den Daten, Datenblättern oder Zertifikaten (gern als PDF-Anhang) freuen wir uns sehr. Wir nennen Sie als Quelle.\n\nDies ist eine einmalige Anfrage zu Produktinformationen, keine Werbung. Wenn Sie keine solchen Anfragen wünschen, genügt eine kurze Antwort.\n\nMit freundlichen Grüßen\n{$sender}\n{$site}";
        }

        return OutreachMessage::create([
            'brand_id' => $brand->id, 'to_email' => $brand->contact_email, 'locale' => $locale,
            'subject' => $subject, 'body' => $body, 'missing' => $missing, 'status' => 'draft',
        ]);
    }

    public function reminder(OutreachMessage $initial): OutreachMessage
    {
        $en = $initial->locale === 'en';
        $intro = $en
            ? "Dear {$initial->brand->name} team,\n\nwe are following up on our request from {$initial->sent_at->format('d/m/Y')} below. A short reply with the available data would already help us a lot. We will not write again after this message.\n\n----\n\n"
            : "Sehr geehrtes {$initial->brand->name}-Team,\n\nwir erlauben uns, an unsere Anfrage vom {$initial->sent_at->format('d.m.Y')} (unten) zu erinnern. Schon eine kurze Antwort mit den vorhandenen Daten hilft uns sehr. Danach schreiben wir Ihnen nicht erneut.\n\n----\n\n";

        return OutreachMessage::create([
            'brand_id' => $initial->brand_id, 'parent_id' => $initial->id, 'kind' => 'reminder',
            'to_email' => $initial->to_email, 'locale' => $initial->locale,
            'subject' => ($en ? 'Re: ' : 'AW: ').$initial->subject, 'body' => $intro.$initial->body,
            'missing' => $initial->missing, 'status' => config('wasser.outreach.auto_send') ? 'approved' : 'draft',
        ]);
    }
}
