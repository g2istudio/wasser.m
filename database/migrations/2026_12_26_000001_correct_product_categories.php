<?php

use App\Models\Category;
use App\Models\Product;
use App\Support\Taxonomy;
use Illuminate\Database\Migrations\Migration;

/**
 * Every published device compared with the category it was listed in (26 Dec 2026). Rules:
 * tankless and tank systems separately, "countertop" only what stands on the worktop or is portable, chillers and
 * carbonators with or without reverse osmosis are dispensers, whole-house systems and empty housings are no drinking
 * water filters, laboratory, industrial and catering plants are commercial.
 */
return new class extends Migration
{
    private const MOVES = [
        'direct-flow-ro' => [
            'alkaviva-perfectlypure-next-gen-reverse-osmosis', 'ao-smith-aos-dfro800-bn', 'apic-ro-ux-600g', 'aquasafe-as5000ff', 'bluewater-spirit-300',
            'culligan-aquasential-tankless-reverse-osmosis-system', 'durlem-purity-max', 'eau-naturelle-osmoseur-700-gpd-a-debit-direct',
            'ecowater-systems-sistema-a-osmosi-inversa-edro', 'ecowater-systems-sistema-filtrante-prismo', 'mrwater-wasserfilteranlage-vamos',
            'mrwater-wasserfilteranlage-new-arctica', 'mrwater-wasserfilteranlage-new-arctica-ohne-hahn', 'nu-aqua-efficiency-series-600-gpd',
            'osmodyn-osmoseur-minikit-hybride-osmodyn', 'osmodyn-slim-pure-osmosegerat', 'osmodyn-vortex-kupfer-gold-silber-ref-premium-aio',
            'viomi-m1', 'viomi-v8-pro', 'waterdrop-g5p700', 'bwt-thero-90-blu', 'frizzlife-pd1000-tam4', 'frizzlife-pd1200', 'frizzlife-pd600-tam3',
            'frizzlife-px500-a', 'frizzlife-px600', 'sydros-ro-600-vita', 'swiss-water-systems-sws-ar24', 'myaqua-1900',
        ],
        'under-sink-ro' => [
            'aquatru-under-sink', 'bela-aqua-evolution-classic-osmoseanlage-mit-tank', 'greifenstein-direct-flow-premium', 'rowa-4-you-h2o-rowa-select-8-l-tank',
            'rowa-4-you-h2o-economy-3-blue', 'sonvita-aqua-quell', 'sonvita-aqua-tower', 'sonvita-pura', 'crystal-quest-thunder-1000c', 'osmolife-point',
        ],
        'countertop-ro' => [
            'hydropure-osmoseur-sur-evier-direct', 'naturewater-by-wiltec-naturewater-66086', 'naturewater-by-wiltec-nw-1000', 'oja-libertos-a-eau-osmosee',
            'osmofresh-fusion-air-2', 'frizzlife-bfro100', 'swiss-water-systems-sws-ar12', 'swiss-water-systems-sws-ca-12', 'swiss-water-systems-sws-ca-24',
        ],
        'water-dispensers' => [
            'acqualife-filtrazione', 'acqualife-sistema-di-filtraggio', 'sprudelux-osmo-flat-untertisch-osmoseanlage-11409',
            'depuratore-acqua-a-osmosi-inversa-per-casa-frigogasatore-fresh-acqua-osmo', 'depuratore-acqua-a-osmosi-inversa-per-casa-frigogasatore-fresh-acqua-osmo-wg',
            'osmodyn-osmose-wasserspender', 'osmolife-osmorefresh-150', 'lg-puricare-self-service-tankless-water-purifier',
            'durlem-proline', 'durlem-sur-pied', 'durlem-sur-table', 'frizzlife-cw5000-ms99',
        ],
        'kitchen-water-systems' => ['bwt-aqa-drink-pure-loft', 'bwt-aqa-drink-pure-urban'],
        'drinking-water-filters' => [
            'brita-on-tap-pro-v-mf', 'brita-on-tap-v', 'bwt-aqa-drink-slim-2-duo', 'carbonit-sanuno-classic', 'carbonit-sanuno-grande-sparset',
            'aquasafe-aq210a', 'riva-alva-skin', 'bwt-quick-clean',
        ],
        'whole-house' => [
            'ao-smith-fc-1000', 'durlem-kit-big-trio', 'durlem-kit-duplex', 'durlem-kit-hydro-duo-rain', 'durlem-kit-triplex-pro', 'durlem-kit-triplex-top-rain',
            'durlem-kit-vario', 'durlem-pur', 'eau-naturelle-filtration-3-niveaux-10', 'eau-naturelle-filtration-4-niveaux-10',
            'atlas-filtri-hydra-self-cleaning-1-npt', 'frei-aquaservice-a200', 'frei-aquaservice-m250-m550',
        ],
        'water-softeners' => ['gewapur-kombinierte-wasserfilteranlage-ecomix'],
        'commercial' => [
            'ao-smith-cro-series-reverse-osmosis-system', 'aquaphor-ro-206s', 'eau-naturelle-osmoseur-professionnel-1400-gpd', 'eau-naturelle-osmoseur-professionnel-800-gpd',
            'ecowater-rohd-4000', 'ecowater-rohd-df-compact', 'frei-aquaservice-fatro-compact', 'frei-aquaservice-fatro-duo', 'frei-aquaservice-fatro-plus',
            'frei-aquaservice-fatro-pro', 'gewapur-gwmobileclean-compact', 'gewapur-gwmobileclean-h-400-liter-umkehrosmoseanlage', 'gewapur-mobile', 'gewapur-gwosl2s',
            'gewapur-gwro-3stufen-edi-20-liter-umkehrosmoseanlage', 'gewapur-osmoseanlage-gwbsl-150', 'gewapur-umkehrosmoseanlage-gwosl-50',
            'oja-dessalinisateur-industriel-1500-a', 'oja-dessalinisateur-portable-300gpd', 'oja-osmoseur-industriel-30-000-lh', 'oja-qube-ex', 'oja-qube-r', 'oja-qube-v',
            'oja-robustos-max', 'oja-aquabox-distributeur-d-eau-osmosee', 'osmodyn-270l-h', 'osmodyn-cp500', 'veolia-capturo-resilient-high-recovery', 'veolia-osiris',
            'grundfos-aqpure', 'gewapur-gw302', 'gewapur-gw325', 'oja-m3',
            'frei-aquaservice-fawa-parallel', 'frei-aquaservice-fawa-pendel', 'oja-25l-a', 'oja-2x20l-a', 'oja-2x25-a', 'oja-duplex-200-700l-fleck',
            'oja-duplex-economique-250-1000l', 'oja-industriel-bibloc-75-300l', 'oja-industriel-bibloc-900-1900l', 'oja-industriel-fleck-200-600l',
            'oja-industriel-fleck-650-1800l', 'oja-professionnel-biblock-50-1300l', 'veolia-ionsoft',
        ],
        'components' => [
            'acquabrevetti-fc-green-v-t', 'atlas-filtri-dp', 'atlas-filtri-dp-ds', 'atlas-filtri-mignon-plus', 'euroacque-filtri-in-plastica-5-mini',
            'euroacque-filtri-in-plastica-7-10-20', 'koch-separation-puron-mp-mbr-module', 'mrwater-alchimator-sauerstoff-mineralisierung',
        ],
    ];

    /** Labels that name a technology the device does not have. */
    private const LABELS = [
        'acqualife-frigogasatore-domestico-a-microfiltrazione' => 'Water Dispenser',
        'acqualife-refrigeratore' => 'Water Dispenser',
        'aquasafe-aq210a' => 'Drinking Water Filter',
        'riva-alva-skin' => 'Shower Filter',
        'mrwater-alchimator-sauerstoff-mineralisierung' => 'Water Vortex',
    ];

    public function up(): void
    {
        foreach (self::MOVES as $category => $slugs) {
            $id = Category::where('slug', $category)->value('id');
            if (! $id) {
                continue; // empty database: the categories come with the import
            }
            foreach (Product::whereIn('slug', $slugs)->get() as $p) {
                // a label such as "Countertop RO" would contradict the new category, "Faucet Filter" or "Reverse Osmosis" does not
                $old = Taxonomy::slugFor($p->category_label);
                $neutral = in_array(mb_strtolower((string) $p->category_label), ['reverse osmosis', 'uv disinfection', 'water softener', 'ion exchange water softening'], true);
                if ($old !== null && $old !== $category && ! $neutral) {
                    $p->category_label = Taxonomy::CATEGORIES[$category][0];
                }
                $p->category_id = $id;
                $p->saveQuietly();
            }
        }
        foreach (self::LABELS as $slug => $label) {
            Product::where('slug', $slug)->update(['category_label' => $label]);
        }
        Product::flushCatalogCache();
    }

    public function down(): void {}
};
