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
        $job = DB::transaction(function () {
            $job = CrawlJob::where('status', 'queued')->orderBy('id')->lockForUpdate()->first();
            $job?->update(['status' => 'running', 'started_at' => now()]);

            return $job;
        });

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

        return response()->json(['ok' => true]);
    }
}
