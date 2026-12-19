<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;

/**
 * One product taxonomy for the whole site. Legacy and agent labels
 * ("Under-sink RO", "Reverse Osmosis", "RO/UNDER_SINK_RO", ...) map onto it.
 */
class Taxonomy
{
    /** slug => [name_en (also the filter value used by app.js), name_de, icon, sort] */
    public const CATEGORIES = [
        'under-sink-ro' => ['Under Sink RO', 'Untertisch-Umkehrosmose', '◫', 10],
        'direct-flow-ro' => ['Tankless RO (Direct Flow)', 'Tanklose Umkehrosmose', '⇶', 20],
        'countertop-ro' => ['Countertop RO', 'Auftisch-Umkehrosmose', '▣', 30],
        'drinking-water-filters' => ['Drinking Water Filters', 'Trinkwasserfilter', '◍', 40],
        'kitchen-water-systems' => ['Kitchen Water Systems', 'Küchen-Wassersysteme', '⌁', 50],
        'water-dispensers' => ['Water Dispensers', 'Wasserspender', '◧', 60],
        'whole-house' => ['Whole House', 'Hauswasserfilter', '⌂', 70],
        'water-softeners' => ['Water Softeners', 'Wasserenthärter', '◇', 80],
        'hydrogen-bottles' => ['Hydrogen Bottles', 'Wasserstoffflaschen', '◒', 90],
        'water-ionizers' => ['Water Ionizers', 'Wasserionisierer', '±', 100],
        'commercial' => ['Commercial & Industrial', 'Gewerbe & Industrie', '▤', 110],
        'components' => ['Membranes & Components', 'Membranen & Komponenten', '⚙', 120],
    ];

    /** lower-cased label => slug; "?ro" means: decide countertop vs under-sink from the product. */
    private const LABELS = [
        'under sink ro' => 'under-sink-ro', 'under-sink ro' => 'under-sink-ro', 'under_sink_ro' => 'under-sink-ro',
        'reverse osmosis' => '?ro', 'ro' => '?ro',
        'direct flow ro' => 'direct-flow-ro', 'tankless ro' => 'direct-flow-ro', 'direct_flow_ro' => 'direct-flow-ro',
        'countertop ro' => 'countertop-ro', 'countertop_ro' => 'countertop-ro',
        'countertop' => 'water-dispensers', 'water dispenser' => 'water-dispensers', 'mains-fed water cooler' => 'water-dispensers',
        'under sink filter' => 'drinking-water-filters', 'drinking water filter' => 'drinking-water-filters',
        'ultrafiltration system' => 'drinking-water-filters', 'activated carbon' => 'drinking-water-filters',
        'kitchen water system' => 'kitchen-water-systems',
        'whole house' => 'whole-house', 'whole_house' => 'whole-house',
        'ion exchange water softening' => 'water-softeners', 'heating water filling' => 'water-softeners', 'water softener' => 'water-softeners',
        'hydrogen bottles' => 'hydrogen-bottles', 'hydrogen generator' => 'hydrogen-bottles', 'hydrogen bottle' => 'hydrogen-bottles',
        'water ionizer' => 'water-ionizers',
        'commercial ro' => 'commercial', 'industrial ro' => 'commercial', 'commercial water system' => 'commercial',
        'membrane bioreactor' => 'commercial', 'aquarium ro' => 'commercial',
        'ro membrane' => 'components', 'filter housing' => 'components', 'sediment filter' => 'components',
        // agent profile labels (category_label "Water Filtration", "Under Sink", "Uv Disinfection", ...)
        'water filtration' => 'drinking-water-filters', 'ultrafiltration' => 'drinking-water-filters',
        'membrane filtration' => 'drinking-water-filters', 'activated carbon filtration' => 'drinking-water-filters',
        'under sink' => '?us', 'uv disinfection' => 'whole-house',
    ];

    public static function ensureCategories(): void
    {
        foreach (self::CATEGORIES as $slug => [$en, $de, $icon, $sort]) {
            Category::updateOrCreate(['slug' => $slug], ['name_en' => $en, 'name_de' => $de, 'icon' => $icon, 'sort' => $sort]);
        }
    }

    public static function slugFor(?string $label, string $context = ''): ?string
    {
        $key = mb_strtolower(trim((string) $label));
        if ($key === '') {
            return null;
        }
        $slug = self::LABELS[$key] ?? self::LABELS[mb_strtolower(basename(str_replace('\\', '/', $key)))] ?? null;
        if ($slug === null) {
            foreach (self::CATEGORIES as $s => [$en]) {
                if (mb_strtolower($en) === $key) {
                    return $s;
                }
            }

            return null;
        }
        if ($slug === '?us') {
            return preg_match('/osmos|\\bRO\\b|reverse/i', $context) ? 'under-sink-ro' : 'drinking-water-filters';
        }
        if ($slug === '?ro') {
            return preg_match('/countertop|tabletop|auftisch|carafe|free-?standing|stand/i', $context) ? 'countertop-ro' : 'under-sink-ro';
        }

        return $slug;
    }

    public static function categoryIdFor(?string $label, string $context = ''): ?int
    {
        $slug = self::slugFor($label, $context);

        return $slug ? Category::where('slug', $slug)->value('id') : null;
    }

    public static function contextOf(Product $p): string
    {
        $card = $p->extra['compare_card'] ?? [];

        return implode(' ', [$p->name, $card['installation'] ?? '', $p->summary ?? '']);
    }
}
