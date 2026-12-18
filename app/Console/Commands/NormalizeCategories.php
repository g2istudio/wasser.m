<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Support\Taxonomy;
use Illuminate\Console\Command;

class NormalizeCategories extends Command
{
    protected $signature = 'wasser:normalize-categories {--force : Also re-map products that already have a category}';

    protected $description = 'Create the unified category list and assign every product to it';

    public function handle(): int
    {
        Taxonomy::ensureCategories();
        $q = Product::query();
        if (! $this->option('force')) {
            $q->whereNull('category_id');
        }
        $unmapped = [];
        foreach ($q->get() as $p) {
            $id = Taxonomy::categoryIdFor($p->category_label, Taxonomy::contextOf($p));
            $id ? $p->update(['category_id' => $id]) : $unmapped[] = "{$p->slug} ({$p->category_label})";
        }
        $this->info('Products without category: '.Product::whereNull('category_id')->count());
        foreach ($unmapped as $u) {
            $this->warn('  '.$u);
        }

        return self::SUCCESS;
    }
}
