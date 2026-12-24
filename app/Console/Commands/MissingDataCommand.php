<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Support\MissingData;
use Illuminate\Console\Command;

class MissingDataCommand extends Command
{
    protected $signature = 'wasser:missing-data
        {slug?* : products; without a slug the lists of all products are refreshed}
        {--checked : the manufacturer\'s page and PDFs of these products were read}
        {--note= : question or remark for the letter to the manufacturer}
        {--na=* : fields that do not apply to these products}
        {--report : show how often each field is missing}';

    protected $description = 'Marks on the product cards which data the manufacturer has to be asked for';

    public function handle(): int
    {
        $slugs = (array) $this->argument('slug');
        $marks = $this->option('checked') || $this->option('note') !== null || $this->option('na');
        if ($marks && ! $slugs) {
            $this->error('--checked, --note and --na need the slugs of the products.');

            return self::FAILURE;
        }
        if ($unknown = array_diff($this->option('na'), array_keys(MissingData::options()))) {
            $this->error('Unknown fields: '.implode(', ', $unknown).'. Known: '.implode(', ', array_keys(MissingData::options())));

            return self::FAILURE;
        }
        if ($absent = array_diff($slugs, Product::whereIn('slug', $slugs)->pluck('slug')->all())) {
            $this->error('No such product: '.implode(', ', $absent));

            return self::FAILURE;
        }
        $count = 0;
        Product::when($slugs, fn ($q) => $q->whereIn('slug', $slugs))->chunkById(200, function ($products) use ($marks, &$count) {
            foreach ($products as $p) {
                if ($marks) {
                    $p->forceFill(array_filter([
                        'sources_checked_at' => $this->option('checked') ? now() : null,
                        'missing_note' => $this->option('note'),
                        'missing_na' => $this->option('na') ? array_values(array_unique([...($p->missing_na ?? []), ...$this->option('na')])) : null,
                    ], fn ($v) => $v !== null));
                    Product::withoutTimestamps(fn () => $p->saveQuietly());
                }
                MissingData::refresh($p);
                $count++;
            }
        });
        $this->info("Products: {$count}");
        if ($this->option('report')) {
            $all = Product::published()->when($slugs, fn ($q) => $q->whereIn('slug', $slugs))->get(['missing_fields', 'sources_checked_at']);
            $this->line('Published: '.$all->count().', sources read: '.$all->whereNotNull('sources_checked_at')->count());
            $this->table(['Field', 'Missing'], $all->pluck('missing_fields')->flatten()->filter()->countBy()->sortDesc()->map(fn ($n, $f) => [$f, $n])->values());
        }

        return self::SUCCESS;
    }
}
