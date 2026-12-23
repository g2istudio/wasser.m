<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\OutreachMessage;
use App\Models\Product;
use App\Support\MissingData;

/** Finds the data a manufacturer could add and writes a factual data request. */
class OutreachComposer
{
    /**
     * Only products whose manufacturer page and PDFs were read: nobody is asked for data they already publish.
     *
     * @return array<string, list<string>> product name => missing items (in the given language)
     */
    public function missingFor(Brand $brand, string $locale = 'de'): array
    {
        $out = [];
        $products = Product::published()->where(fn ($q) => $q->where('brand_id', $brand->id)->orWhere('brand_name', $brand->name))
            ->whereNotNull('sources_checked_at')->with('replacementFilters', 'spareParts', 'category')->orderBy('name')->get();
        foreach ($products as $p) {
            $missing = array_map(fn ($field) => MissingData::label($field, $locale), MissingData::for($p));
            if ($p->missing_note) {
                $missing[] = $p->missing_note;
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
