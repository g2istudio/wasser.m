<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\CrawlSource;
use Illuminate\Console\Command;

class SeedCrawlSources extends Command
{
    protected $signature = 'wasser:seed-crawl-sources';

    protected $description = 'Create one weekly crawl source per brand that has an official website';

    public function handle(): int
    {
        $n = 0;
        foreach (Brand::whereNotNull('website')->get() as $brand) {
            CrawlSource::firstOrCreate(['brand_id' => $brand->id, 'kind' => 'domain'], [
                'name' => $brand->name,
                'url' => $brand->website,
                'frequency_hours' => 168,
                'priority' => 5,
                'active' => true,
                'next_run_at' => now()->addMinutes($n * 20), // spread the first runs
            ]) && $n++;
        }
        $this->info("Crawl sources: ".CrawlSource::count());

        return self::SUCCESS;
    }
}
