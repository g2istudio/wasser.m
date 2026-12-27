<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\FilterCatalog;
use Illuminate\Http\Request;

/** Replacement filters and spare parts: /ersatzfilter, by type, by brand and one page per filter. */
class FilterController extends Controller
{
    public function index(Request $request)
    {
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $data = FilterCatalog::all();
        $device = null;
        if ($text('geraet') !== '') {
            $slug = $text('geraet');
            if (! isset($data['devices'][$slug])) {
                return Product::published()->where('slug', $slug)->exists() ? redirect('/products/'.$slug, 302) : redirect('/ersatzfilter', 302);
            }
            $device = Product::published()->with('brand', 'category', 'replacementFilters', 'spareParts')->where('slug', $slug)->first();
        } elseif ($text('marke') !== '') {  // the form without JavaScript
            return redirect(FilterCatalog::brands()->has($text('marke')) ? '/ersatzfilter/marke/'.$text('marke') : '/ersatzfilter', 302);
        }
        $q = $device ? '' : mb_substr($text('q'), 0, 100);

        return view('filters.index', [
            'device' => $device,
            'q' => $q,
            'found' => $q !== '' ? FilterCatalog::search($q) : null,
            'brands' => FilterCatalog::brands(),
            'types' => FilterCatalog::typeCounts(),
            'items' => $items = FilterCatalog::items(),
            'deviceCount' => count($data['devices']),
            'popular' => $items->where('kind', 'filter')->where('checked_device', true)->whereNotNull('image')->whereNotNull('price_eur')
                ->sortByDesc('device_count')->unique(fn ($i) => array_key_first($i['brands']))->take(8)->values(),
        ]);
    }

    public function type(Request $request, string $key)
    {
        $counts = FilterCatalog::typeCounts();
        if (! isset(FilterCatalog::TYPES[$key], $counts[$key])) {
            return PageController::notFound();
        }
        $all = FilterCatalog::items()->where('type', FilterCatalog::TYPES[$key][0]);
        $brand = is_string($request->query('marke')) ? $request->query('marke') : '';
        $brands = FilterCatalog::brands()->filter(fn ($b) => $all->contains(fn ($i) => isset($i['brands'][$b['slug']])));
        $list = $brands->has($brand) ? $all->filter(fn ($i) => isset($i['brands'][$brand])) : $all;
        // cards with a price and a photo first, then those that fit the most devices
        $list = $list->sortBy([fn ($a, $b) => [$b['price_eur'] !== null, $b['image'] !== null, $b['device_count'], $a['name']] <=> [$a['price_eur'] !== null, $a['image'] !== null, $a['device_count'], $b['name']]])->values();
        $pages = max(1, (int) ceil($list->count() / FilterCatalog::PER_PAGE));
        $page = is_numeric($request->query('seite')) ? (int) $request->query('seite') : 1;
        if ($page < 1 || $page > $pages) {
            return PageController::notFound();
        }

        return view('filters.type', ['key' => $key, 'type' => FilterCatalog::TYPES[$key], 'facts' => FilterCatalog::facts($all), 'total' => $all->count(),
            'list' => $list->forPage($page, FilterCatalog::PER_PAGE)->values(), 'listCount' => $list->count(), 'page' => $page, 'pages' => $pages,
            'brands' => $brands, 'brand' => $brands->has($brand) ? $brand : '', 'types' => $counts]);
    }

    public function brand(string $slug)
    {
        $brand = FilterCatalog::brands()->get($slug);
        if (! $brand) {
            return \App\Models\Brand::public()->where('slug', $slug)->whereHas('products', fn ($q) => $q->published())->exists()
                ? redirect('/brands/'.$slug, 302) : PageController::notFound();
        }
        $data = FilterCatalog::all();

        return view('filters.brand', ['brand' => $brand, 'items' => $data['items'],
            'own' => collect($data['items'])->filter(fn ($i) => isset($i['brands'][$slug])),
            'devices' => collect($data['devices'])->where('brand', $slug)->sortBy(fn ($d) => mb_strtolower($d['name']), SORT_NATURAL)->values()]);
    }

    public function show(string $slug)
    {
        $data = FilterCatalog::all();
        $item = $data['items'][$slug] ?? null;
        if (! $item) {
            return isset($data['aliases'][$slug]) ? redirect('/ersatzfilter/'.$data['aliases'][$slug], 301) : PageController::notFound();
        }
        $devices = collect($item['devices'])->map(fn ($s) => $data['devices'][$s])->values();
        // what else these devices need: filters shared by most of them first
        $also = $devices->flatMap(fn ($d) => $d['filters'])->countBy()->forget($slug)->sortDesc()->keys()->take(6)->map(fn ($s) => $data['items'][$s])->values();

        return view('filters.show', compact('item', 'devices', 'also'));
    }

    /** @return list<string> */
    public static function sitemapPaths(): array
    {
        return ['ersatzfilter',
            ...array_map(fn ($k) => 'ersatzfilter/typ/'.$k, array_keys(FilterCatalog::typeCounts())),
            ...FilterCatalog::brands()->map(fn ($b) => 'ersatzfilter/marke/'.$b['slug'])->values()->all(),
            ...FilterCatalog::items()->filter(FilterCatalog::indexable(...))->keys()->map(fn ($s) => 'ersatzfilter/'.$s)->all()];
    }
}
