<?php

namespace App\Console\Commands;

use App\Services\CompanyDiscovery;
use Illuminate\Console\Command;

class DiscoveryTick extends Command
{
    protected $signature = 'wasser:discovery';

    protected $description = 'Continuous European company discovery: search, fill the current batch of companies, follow crawl progress';

    public function handle(CompanyDiscovery $discovery): int
    {
        foreach ($discovery->tick() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
