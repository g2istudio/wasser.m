<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;

class BackfillPriceHistory extends Command
{
    protected $signature = 'wasser:backfill-price-history';

    protected $description = 'Record the current price for products that have no price history yet';

    public function handle(): int
    {
        $n = 0;
        Product::whereNotNull('price')->whereDoesntHave('priceHistory')->each(function (Product $p) use (&$n) {
            $p->priceHistory()->create(['price' => $p->price, 'currency' => $p->currency ?: 'EUR', 'source' => 'import', 'recorded_at' => $p->updated_at ?? now()]);
            $n++;
        });
        $this->info("Price history backfilled: {$n}");

        return self::SUCCESS;
    }
}
