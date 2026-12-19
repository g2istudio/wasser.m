<?php

namespace App\Console\Commands;

use App\Models\CrawlJob;
use App\Models\CrawlSource;
use Illuminate\Console\Command;

class ScheduleCrawls extends Command
{
    protected $signature = 'wasser:schedule-crawls {--source= : Queue one source now} {--retry-failed : Queue again every source whose last run failed}';

    protected $description = 'Queue agent jobs for crawl sources that are due';

    public function handle(): int
    {
        if ($this->option('retry-failed')) {
            CrawlSource::where('last_status', 'failed')->update(['next_run_at' => null]);
            $failedSourceIds = CrawlJob::where('status', 'failed')->pluck('crawl_source_id')->filter()->unique();
            CrawlSource::whereIn('id', $failedSourceIds)->whereDoesntHave('jobs', fn ($q) => $q->where('status', 'done'))->update(['next_run_at' => null]);
        }

        $sources = $this->option('source')
            ? CrawlSource::whereKey($this->option('source'))->get()
            : CrawlSource::where('active', true)->where(fn ($q) => $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', now()))->orderBy('priority')->get();

        foreach ($sources as $source) {
            if ($source->jobs()->whereIn('status', ['queued', 'running'])->exists()) {
                continue;
            }
            CrawlJob::create(['crawl_source_id' => $source->id, 'command' => $source->command(), 'status' => 'queued']);
            $source->update(['next_run_at' => now()->addHours($source->frequency_hours)]);
            $this->line("queued: {$source->name}");
        }

        // Jobs that a crashed agent never reported back.
        CrawlJob::where('status', 'running')->where('started_at', '<', now()->subHours(3))
            ->update(['status' => 'failed', 'finished_at' => now(), 'log' => 'Timed out without report']);

        return self::SUCCESS;
    }
}
