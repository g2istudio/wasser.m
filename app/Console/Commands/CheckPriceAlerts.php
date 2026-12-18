<?php

namespace App\Console\Commands;

use App\Mail\PriceDropped;
use App\Models\PriceAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class CheckPriceAlerts extends Command
{
    protected $signature = 'wasser:check-price-alerts';

    protected $description = 'Email confirmed subscribers whose product got cheaper';

    public function handle(): int
    {
        $sent = 0;
        PriceAlert::whereNotNull('confirmed_at')->with('product')->chunkById(200, function ($alerts) use (&$sent) {
            foreach ($alerts as $alert) {
                $p = $alert->product;
                if (! $p || $p->price === null || $alert->price_at_signup === null) {
                    continue;
                }
                $hit = $alert->target_price ? $p->price <= $alert->target_price : $p->price < $alert->price_at_signup;
                if ($hit && $p->price < $alert->price_at_signup) {
                    Mail::to($alert->email)->send(new PriceDropped($alert, $alert->price_at_signup));
                    $alert->update(['notified_at' => now(), 'price_at_signup' => $p->price]);
                    $sent++;
                }
            }
        });
        $this->info("Price alerts sent: {$sent}");

        return self::SUCCESS;
    }
}
