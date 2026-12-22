<?php

namespace App\Services;

use App\Models\Product;

/**
 * What belongs in the catalogue: a water treatment system with its own photo, source page and category.
 * Everything else the agent sends (parts, refills, section pages, installation reports, duplicates) stays
 * hidden in review with the reason. Batch and company approval publish only cards without a reason; a single
 * card can still be published by hand in the admin.
 */
class PublishGate
{
    /** The thing itself is a part or refill. "Umkehrosmoseanlage mit Ersatzfilter" names a system first and passes. */
    private const PART = '/^\W*(?:\p{L}+[ -]){0,2}?(ersatz\p{L}*|nachfüll\p{L}*|dichtung\p{L}*|o-?ring\p{L}*|verschraubung\p{L}*|schlauch|schläuche|'
        .'halterung|wandhalter\p{L}*|montageset|anschluss-?set|adapter\p{L}*|kugelhahn|absperrventil|eckventil|manometer|regeneriersalz|salztabletten|'
        .'filterkerze\p{L}*|filterpatrone\p{L}*|filterkartusche\p{L}*|kartusche\p{L}*|membran(?:e|en)?|filtereinsatz|filterelement|reiniger|teststreifen|gutschein|'
        .'cartouches?|membranes?|résine|joints?|raccords?|robinets?|mitigeurs?|consommables?|pièces?|'
        .'cartucc(?:ia|e)|ricamb[io]|rubinett[oi]|guarnizion[ei]|raccord[oi]|'
        .'cartuchos?|recambios?|repuestos?|grifos?|membranas?|juntas?|'
        .'replacement|refills?|spare|cartridges?|o-rings?|fittings?|hose|faucets?|housing|wrench)(?!\p{L})/iu';

    /** Work done for a customer, a service or a section of a site, not a product. */
    private const SERVICE = '/^\W*(installa(?:tion|zione|zioni|ción|ciones|tie)|instalaci(?:ón|ones)|montage|montaggio|montaje|einbau|wartung|reparatur|service|'
        .'manutenzione|mantenimiento|maintenance|entretien|dépannage|assistenza|sostituzione|realizzazion[ei]|referenz(?:en)?|lavori|intervento|'
        .'servicios?|servizi|noticias?|news|blog|ratgeber|kontakt|contact|chi siamo|über uns)(?!\p{L})/iu';

    private const SYSTEM = '/osmose|osmosi|ósmosis|osmosis|anlage|system|sistema|impianto|equipo|adoucisseur|addolcitor|descalcificador|softener|enthärt|depurator|purificat|wasserspender|fontaine|fuente/iu';

    /** @return list<string> German reasons for the admin; empty = may be published */
    public function reasons(Product $p): array
    {
        $out = [];
        $name = trim(preg_replace('/^'.preg_quote((string) $p->brand_name, '/').'\s+/iu', '', (string) $p->name));
        if (mb_strlen($name) < 2) {
            $out[] = 'kein Modellname';
        }
        if (preg_match(self::SERVICE, $name)) {
            $out[] = 'Dienstleistung, Einbau oder Seitenbereich';
        } elseif (preg_match(self::PART, $name, $m, PREG_OFFSET_CAPTURE) && ! preg_match(self::SYSTEM, substr($name, 0, $m[1][1]))) {
            $out[] = 'Ersatzteil oder Zubehör';
        }
        if (! $p->image) {
            $out[] = 'kein Foto';
        } elseif (Product::where('brand_id', $p->brand_id)->where('image', $p->image)->whereKeyNot($p->id)->count() >= 2) {
            $out[] = 'dasselbe Foto bei mehreren Modellen';
        }
        if (AgentProductImporter::urlKey($p->source_url) === '') {
            $out[] = 'keine Herstellerseite';
        }
        if (! $p->category_id) {
            $out[] = 'keine Kategorie';
        }
        if ($twin = $this->publishedTwin($p, $name)) {
            $out[] = 'Dublette von '.$twin->fullName();
        }

        return $out;
    }

    public function passes(Product $p): bool
    {
        return $this->reasons($p) === [];
    }

    /** A published card of the same brand with the same name (spelling aside) or the same manufacturer page. */
    private function publishedTwin(Product $p, string $name): ?Product
    {
        $key = self::nameKey($name);
        $url = AgentProductImporter::urlKey($p->source_url);

        return Product::published()->where('brand_id', $p->brand_id)->whereKeyNot($p->id)->get()->first(function (Product $o) use ($key, $url) {
            $other = preg_replace('/^'.preg_quote((string) $o->brand_name, '/').'\s+/iu', '', (string) $o->name);

            return ($key !== '' && self::nameKey($other) === $key) || ($url !== '' && AgentProductImporter::urlKey($o->source_url) === $url);
        });
    }

    private static function nameKey(string $name): string
    {
        // "+" tells models apart ("VSlim 4" and "VSlim 4+")
        return preg_replace('/[^\p{L}\p{N}+]+/u', '', mb_strtolower($name));
    }
}
