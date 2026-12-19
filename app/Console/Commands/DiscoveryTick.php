<?php

namespace App\Console\Commands;

use App\Services\CompanyDiscovery;
use Illuminate\Console\Command;

class DiscoveryTick extends Command
{
    protected $signature = 'wasser:discovery {--reopen-empty : crawl every company of the open batch that ended without systems again}
        {--recheck : apply the current rules (Europe only, real company names) to candidates accepted earlier}';

    protected $description = 'Continuous European company discovery: search, fill the current batch of companies, follow crawl progress';

    public function handle(CompanyDiscovery $discovery): int
    {
        if ($this->option('reopen-empty')) {
            $batch = \App\Models\DiscoveryBatch::where('status', '!=', 'approved')->orderBy('number')->first();
            foreach ($batch?->companies()->where('status', 'empty')->get() ?? [] as $company) {
                $discovery->reopen($company);
                $this->line("reopened: {$company->name}");
            }
        }
        if ($this->option('recheck')) {
            foreach ($discovery->recheckCandidates() as $line) {
                $this->line($line);
            }
        }
        foreach ($discovery->tick() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
