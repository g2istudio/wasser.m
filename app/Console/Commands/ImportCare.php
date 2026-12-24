<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ReplacementFilter;
use App\Support\MissingData;
use App\Support\Tco;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Curated replacement filters, spare parts, reduction rates, warranty, videos and service contacts.
 * Safe to run again: rows are found by link, article number or name and updated, nothing is deleted. Rows entered in the
 * admin panel or by a brand only get their empty fields filled, and filter lists the brand maintains are left alone.
 */
class ImportCare extends Command
{
    protected $signature = 'wasser:import-care {--file= : default database/data/product-care.json} {--dry-run : only show what would change}
        {--refresh : also rewrite the rows of an earlier import, after corrections in the file}';

    protected $description = 'Loads replacement filters, spare parts and service data of the products';

    /** Names that crawled tables left behind instead of a filter name. */
    private const NO_NAME = '/^(filterwechsel|membranwechsel|&|ft-line)/iu';

    /** @var list<string> normalised names of rows on the current product that the data file covers */
    private array $checked = [];

    public function handle(): int
    {
        $file = $this->option('file') ?: database_path('data/product-care.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data) || ! isset($data['products'], $data['checked'])) {
            $this->error("Not readable: {$file}");

            return self::FAILURE;
        }
        $n = ['products' => 0, 'new' => 0, 'updated' => 0, 'unchanged' => 0, 'hidden' => 0, 'brand keeps its list' => 0, 'brands' => 0];
        $absent = [];
        DB::beginTransaction();
        foreach ($data['products'] as $entry) {
            $product = Product::where('slug', $entry['slug'])->first();
            if (! $product) {
                $absent[] = $entry['slug'];

                continue;
            }
            $n['products']++;
            $care = array_intersect_key($entry, array_flip(['removes', 'removes_named', 'persons', 'warranty', 'spare_parts', 'videos']));
            if ($care) {
                // values an admin entered win
                $product->care = ($product->care ?? []) + $care;
                Product::withoutTimestamps(fn () => $product->saveQuietly());
            }
            if (in_array('filters', $product->brand_fields ?? [], true)) {
                $n['brand keeps its list']++;
            } else {
                $this->items($product, $entry, $entry['checked'] ?? $data['checked'], $n);
            }
        }
        foreach ($data['brands'] ?? [] as $name => $service) {
            $n['brands'] += Brand::where('name', $name)->whereNull('service')->update(['service' => json_encode($service, JSON_UNESCAPED_SLASHES)]);
        }
        $suspicious = $this->suspicious();
        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('Dry run: nothing was saved.');
        } else {
            DB::commit();
            Product::flushCatalogCache();
            Product::with('replacementFilters', 'spareParts', 'category')->chunkById(200, fn ($all) => $all->each(fn ($p) => MissingData::refresh($p)));
        }
        foreach ($n as $what => $count) {
            $this->line("{$what}: {$count}");
        }
        if ($suspicious) {
            $this->warn('Please check the yearly cost: '.count($suspicious));
            array_map(fn ($line) => $this->line('  '.$line), $suspicious);
        }
        if ($absent) {
            $this->warn('Not in the catalogue: '.count($absent).' ('.implode(', ', array_slice($absent, 0, 10)).(count($absent) > 10 ? ', …' : '').')');
        }

        return self::SUCCESS;
    }

    /**
     * Cards whose yearly cost looks wrong: filters dearer than the device, or two counted filters of one kind.
     *
     * @return list<string>
     */
    private function suspicious(): array
    {
        $out = [];
        foreach (Product::published()->with('replacementFilters', 'category')->orderBy('slug')->get() as $p) {
            $counted = $p->replacementFilters->filter->isCounted();
            $year = Tco::running($p)['filters'] ?? 0;
            if ($p->price > 0 && $year > $p->price && strtoupper($p->currency ?: 'EUR') === 'EUR') {
                $out[] = "{$p->slug}: filters ".round($year)." € a year, device {$p->price} €";
            }
            $twice = $counted->countBy(fn ($f) => $f->filter_type ?: 'name '.self::norm($f->name))->filter(fn ($count) => $count > 1)->keys()
                ->merge($counted->whereNotNull('model_number')->countBy(fn ($f) => 'no. '.self::norm($f->model_number))->filter(fn ($count) => $count > 1)->keys());
            if ($twice->isNotEmpty()) {
                $out[] = "{$p->slug}: counted twice ".$twice->implode(', ');
            }
            // the price of a pack taken for one filter multiplies the yearly cost
            foreach ($counted as $f) {
                if ($f->price !== null && (int) $f->pack_size < 2 && preg_match('/\b(?:[2-9]|1[0-9])\s*(?:er[\s-]*(?:pack|set|box)|stück|filter\b|x\s*\d+er)/iu', $f->name)) {
                    $out[] = "{$p->slug}: pack counted as one filter: {$f->name}";
                }
            }
            // rows of the old site next to checked ones of the same device
            if ($counted->contains('origin', 'curated') && $counted->contains('origin', 'manual')) {
                $out[] = "{$p->slug}: unchecked next to checked: ".$counted->where('origin', 'manual')->pluck('name')->implode(' | ');
            }
        }

        return $out;
    }

    private function items(Product $product, array $entry, string $checked, array &$n): void
    {
        $free = $product->careItems()->get()->sortByDesc('visible')->keyBy('id');
        $known = array_map(self::norm(...), array_merge(...array_map(fn ($i) => $i['was'] ?? [], $entry['items'] ?? []) ?: [[]]));
        $names = array_map(fn ($i) => self::norm($i['name']), $entry['items'] ?? []);
        // the filters of the old site carry the origin "manual" too: those named in the file were checked for it
        $this->checked = [...$known, ...array_map(self::norm(...), [...($entry['hide'] ?? []), ...($entry['uncount'] ?? [])])];
        foreach ($entry['items'] ?? [] as $sort => $item) {
            $row = $this->find($free, $item);
            if ($row) {
                $free->forget($row->id);
            }
            $row = $row ?? new ReplacementFilter(['product_id' => $product->id, 'origin' => 'curated']);
            $isNew = ! $row->exists;
            $this->fill($row, $item, $sort + 1, $checked);
            if (! $isNew && ! $row->isDirty()) {
                $n['unchanged']++;

                continue;
            }
            $row->saveQuietly();
            $n[$isNew ? 'new' : 'updated']++;
        }
        foreach ($free as $row) {
            // the crawl saved some filters twice: the first row was updated above, the second only repeats it
            $double = (! $this->byHand($row) && in_array(self::norm($row->name), $known, true))
                || ($row->origin !== 'brand' && in_array(self::norm($row->name), $names, true));
            if ($row->visible && ($double || in_array($row->name, $entry['hide'] ?? [], true))) {
                $row->visible = false;
                $n['hidden']++;
            }
            if (in_array($row->name, $entry['uncount'] ?? [], true)) {
                $row->counts = false;
            }
            if ($row->isDirty()) {
                $row->saveQuietly();
            }
        }
    }

    private static function norm(mixed $v): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $v));
    }

    private function byHand(ReplacementFilter $row): bool
    {
        return $row->origin === 'brand' || ($row->origin === 'manual' && ! in_array(self::norm($row->name), $this->checked, true));
    }

    private function find($free, array $item): ?ReplacementFilter
    {
        $norm = self::norm(...);
        $was = array_map($norm, [...($item['was'] ?? []), $item['name']]);
        $number = $norm($item['number'] ?? '');

        return $free->first(fn ($r) => $r->origin === 'curated' && $r->source_url === $item['url'] && $norm($r->model_number) === $number)
            ?? $free->first(fn ($r) => in_array($norm($r->name), $was, true))
            ?? $free->first(fn ($r) => $r->source_url === $item['url'])
            ?? $free->first(fn ($r) => mb_strlen($number) > 2 && $norm($r->model_number) === $number);
    }

    private function fill(ReplacementFilter $row, array $item, int $sort, string $checked): void
    {
        $byHand = $row->exists && $this->byHand($row);
        // a price that was read later (agent, admin) is not set back by a second run
        $read = $row->checked_at?->toDateString();
        // a row the agent read on the same day has not been compared with the file yet
        $newer = $row->exists && ! $byHand && ($this->option('refresh') || ! $read || $read < $checked || ($read === $checked && $row->origin !== 'curated'));
        $set = function (string $field, mixed $value, bool $overwrite) use ($row) {
            if ($value !== null && ($overwrite || $row->{$field} === null || $row->{$field} === '')) {
                $row->{$field} = $value;
            }
        };
        if (! $row->exists || $newer || preg_match(self::NO_NAME, (string) $row->name)) {
            $row->name = $item['name'];
        }
        $set('model_number', $item['number'] ?? null, false);
        $set('filter_type', $item['type'] ?? null, $newer);
        $set('source_url', $item['url'], $newer);
        if ($row->image_source === null) {
            $set('image', $item['image'] ?? null, false);
        }
        if (isset($item['months']) && ($newer || $row->lifetime_months === null)) {
            $row->lifetime_months = $item['months'];
            $row->lifetime_min_months = $item['months_min'] ?? null;
        }
        // a price is not swapped for one in another currency: foreign shops quote the same filter in dollars
        $foreign = $row->price !== null && $row->currencyCode() !== strtoupper($item['currency'] ?? 'EUR');
        if (isset($item['price']) && ($row->price === null || ($newer && ! $foreign))) {
            $row->price = $item['price'];
            $row->currency = $item['currency'] ?? 'EUR';
        }
        if (! $row->exists || $newer) {
            $row->fill(['kind' => $item['kind'], 'counts' => $item['counted'] ?? ($row->counts ?? true), 'pack_size' => $item['pack'] ?? 1, 'sort' => $sort, 'visible' => true]);
            $row->currency ??= 'EUR';
        } elseif (! $byHand && isset($item['pack'], $item['price']) && (float) $row->price === (float) $item['price']) {
            // the same price for a pack: the count is corrected on a row that was read already
            $row->pack_size = $item['pack'];
        }
        if (! $row->exists || $newer) {
            $row->checked_at = $checked;
            // the import agent deletes and rewrites its own rows
            $row->origin = 'curated';
        }
    }
}
