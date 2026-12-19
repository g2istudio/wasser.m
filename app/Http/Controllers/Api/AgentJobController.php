<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrawlJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Job queue for the Python agent worker (signed like the import API). */
class AgentJobController extends Controller
{
    public function claim(): JsonResponse
    {
        // One claim at a time: between reading the running sources and the commit a parallel worker
        // could otherwise take a second job of the same site.
        // a job left "running" by a worker that died (connection reset, restart) goes back to the queue once,
        // after the longest possible run (discover + process-pending + publish) plus a margin
        $stale = (int) config('wasser.agent_stale_minutes', 75);
        CrawlJob::where('status', 'running')->where('started_at', '<', now()->subMinutes($stale))->get()
            ->each(function (CrawlJob $j) {
                $retried = str_contains((string) $j->log, '[requeued after a stalled run]');
                $j->update($retried
                    ? ['status' => 'failed', 'finished_at' => now(), 'log' => trim($j->log."\nstalled twice, given up")]
                    : ['status' => 'queued', 'started_at' => null, 'log' => trim($j->log."\n[requeued after a stalled run]")]);
            });
        $job = \Illuminate\Support\Facades\Cache::lock('agent-jobs-claim', 15)->block(10, fn () => DB::transaction(function () {
            // Company searches (no source) go first so new candidates do not wait behind long brand crawls.
            // Then the companies of the running discovery batch, then routine re-crawls of known brands.
            $batchSources = \App\Models\CompanyCandidate::where('status', 'crawling')->whereNotNull('crawl_source_id')->pluck('crawl_source_id')->all();
            $query = CrawlJob::where('status', 'queued');
            // Parallel workers: never two jobs of one site at once (politeness per domain),
            // and only one source-less job (company search, shared search API quota) at a time.
            $runningSources = CrawlJob::where('status', 'running')->where('started_at', '>', now()->subHours(2))->whereNotNull('crawl_source_id')->pluck('crawl_source_id')->all();
            if ($runningSources) {
                $query->where(fn ($q) => $q->whereNull('crawl_source_id')->orWhereNotIn('crawl_source_id', $runningSources));
            }
            if (CrawlJob::where('status', 'running')->where('started_at', '>', now()->subHours(2))->whereNull('crawl_source_id')->exists()) {
                $query->whereNotNull('crawl_source_id');
            }
            $query->orderByRaw('CASE WHEN crawl_source_id IS NULL THEN 0 '
                .($batchSources ? 'WHEN crawl_source_id IN ('.implode(',', array_map('intval', $batchSources)).') THEN 1 ' : '')
                .'ELSE 2 END');
            $job = $query->orderBy('id')->lock('for update skip locked')->first();
            $job?->update(['status' => 'running', 'started_at' => now()]);

            return $job;
        }));

        return response()->json(['job' => $job ? ['id' => $job->id, 'command' => $job->command] : null]);
    }

    public function report(Request $request, CrawlJob $job): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:done,failed'],
            'log' => ['nullable', 'string', 'max:200000'],
            'stats' => ['nullable', 'array'],
        ]);
        $job->update(['status' => $data['status'], 'finished_at' => now(), 'log' => $data['log'] ?? null, 'stats' => $data['stats'] ?? null]);
        $job->source?->update([
            'last_run_at' => now(),
            'last_status' => $data['status'],
            'last_message' => mb_substr((string) ($data['log'] ?? ''), -1000),
        ]);
        app(\App\Services\CompanyDiscovery::class)->afterJob($job->fresh());

        return response()->json(['ok' => true]);
    }

    /** Official sites for the agent: public brands plus hidden companies of the running discovery batch. */
    public function sites(): JsonResponse
    {
        $sites = \App\Models\Brand::whereNotNull('website')
            ->where(fn ($q) => $q->whereNull('discovery_status')->orWhere('discovery_status', 'pending'))
            ->orderBy('id')->get(['name', 'slug', 'website'])
            ->map(fn ($b) => ['name' => $b->name, 'slug' => $b->slug, 'website' => $b->website]);

        return response()->json(['ok' => true, 'sites' => $sites->values()]);
    }
}
