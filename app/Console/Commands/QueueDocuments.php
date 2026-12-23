<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\DocumentImportController;
use App\Models\CrawlJob;
use App\Models\Product;
use Illuminate\Console\Command;

class QueueDocuments extends Command
{
    protected $signature = 'wasser:documents {--limit=20 : products per agent job}';

    protected $description = 'Queue an agent job that reads the manufacturers\' PDFs of products not checked yet';

    public function handle(): int
    {
        if (! config('wasser.documents_enabled')) {
            return self::SUCCESS;
        }
        $due = DocumentImportController::due(Product::query())->count();
        $open = CrawlJob::whereNull('crawl_source_id')->whereIn('status', ['queued', 'running'])->get()
            ->contains(fn (CrawlJob $j) => ((array) $j->command)[0] === 'documents');
        if ($due > 0 && ! $open) {
            CrawlJob::create(['command' => ['documents', '--limit', (string) (int) $this->option('limit'), '--max-http-requests', '150'], 'status' => 'queued']);
            $this->line("queued: documents ({$due} products left)");
        }

        return self::SUCCESS;
    }
}
