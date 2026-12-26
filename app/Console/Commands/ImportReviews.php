<?php

namespace App\Console\Commands;

use App\Console\Concerns\StoresPhotos;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Console\Command;

/**
 * Reviews found on other sites, summarised in our own words. They all start as "pending"; a review that is already
 * there is never changed again (it may be edited, approved or rejected), only photos that failed to load are retried.
 * The data file names the original authors and holds unapproved texts, so it is not part of this public repository.
 */
class ImportReviews extends Command
{
    use StoresPhotos;

    protected $signature = 'wasser:import-reviews {--file= : default storage/app/private/external-reviews.json} {--dry-run : only show what would change}';

    protected $description = 'Puts summaries of external reviews into the approval queue';

    public function handle(): int
    {
        $file = $this->option('file') ?: storage_path('app/private/external-reviews.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data)) {
            $this->error("Not readable: {$file}");

            return self::FAILURE;
        }
        $n = ['new' => 0, 'already there' => 0, 'not in the catalogue' => 0, 'photos loaded' => 0, 'photos failed' => 0];
        $products = Product::whereIn('slug', array_column($data, 'product'))->pluck('id', 'slug');
        foreach ($data as $entry) {
            $review = Review::firstWhere('legacy_id', $entry['key']);
            if (! $review && ! isset($products[$entry['product']])) {
                $n['not in the catalogue']++;
                $this->line("{$entry['product']}: not in the catalogue");

                continue;
            }
            $n[$review ? 'already there' : 'new']++;
            if ($this->option('dry-run')) {
                continue;
            }
            $review ??= Review::create([
                'legacy_id' => $entry['key'],
                'product_id' => $products[$entry['product']],
                'author' => 'Kundenmeinung ('.$entry['source'].')',
                'rating' => $entry['rating'],
                'body' => $entry['de'],
                'body_en' => $entry['en'],
                'locale' => 'de',
                'status' => 'pending',
                'source_name' => $entry['source'],
                'source_url' => $entry['url'],
                'source_date' => $entry['date'],
                'source_author' => $entry['author'],
                'source_photos' => array_map(fn ($url) => ['url' => $url, 'path' => null], $entry['photos']) ?: null,
            ]);
            $this->loadPhotos($review, $n);
        }
        if ($this->option('dry-run')) {
            $this->warn('Dry run: nothing was saved.');
        }
        foreach ($n as $what => $count) {
            $this->line("{$what}: {$count}");
        }

        return self::SUCCESS;
    }

    /** @param array<string, int> $n */
    private function loadPhotos(Review $review, array &$n): void
    {
        $photos = $review->source_photos ?? [];
        foreach ($photos as $i => $photo) {
            if (! $photo['path'] && $review->status === 'pending') {
                $photos[$i]['path'] = $this->store($photo['url'], "review-photos/{$review->id}-{$i}-{hash}.webp", 1200, 3, null, 'local');
                $n[$photos[$i]['path'] ? 'photos loaded' : 'photos failed']++;
            }
        }
        if ($photos !== ($review->source_photos ?? [])) {
            $review->update(['source_photos' => $photos]);
        }
    }
}
