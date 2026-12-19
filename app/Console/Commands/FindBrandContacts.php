<?php

namespace App\Console\Commands;

use App\Models\Brand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Finds a contact address on the brand's own website (Impressum / Kontakt).
 * Needs outbound HTTP: on Beget run it in the host-network "tools" service.
 */
class FindBrandContacts extends Command
{
    protected $signature = 'wasser:find-brand-contacts {--brand= : slug} {--force : also brands that already have an address}';

    protected $description = 'Look up contact e-mail addresses on manufacturer websites';

    private const PATHS = ['/impressum', '/kontakt', '/imprint', '/contact', '/pages/contact', '/pages/impressum', '/contact-us', '/'];

    private const PREFERRED = ['presse', 'press', 'marketing', 'info', 'kontakt', 'contact', 'service', 'kundenservice', 'customer', 'care', 'support', 'help', 'hello', 'hallo', 'sales', 'vertrieb', 'office', 'mail', 'anfrage', 'team', 'shop', 'order'];

    public function handle(): int
    {
        $q = Brand::whereNotNull('website')->where('outreach_opt_out', false);
        if ($slug = $this->option('brand')) {
            $q->where('slug', $slug);
        } elseif (! $this->option('force')) {
            $q->whereNull('contact_email');
        }
        $found = 0;
        foreach ($q->get() as $brand) {
            $base = rtrim((string) $brand->website, '/');
            $host = preg_replace('/^www\./', '', (string) parse_url($base, PHP_URL_HOST));
            if (! $host) {
                continue;
            }
            $best = null;
            foreach (self::PATHS as $path) {
                try {
                    $res = Http::timeout(15)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WasserMarketBot/1.0; +'.config('wasser.site_url').')'])->get($base.$path);
                } catch (\Throwable) {
                    continue;
                }
                if (! $res->ok()) {
                    continue;
                }
                $html = html_entity_decode(str_replace(['[at]', '(at)', ' at '], '@', $res->body()));
                preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $html, $m);
                $emails = collect($m[0])->map(fn ($e) => mb_strtolower(trim($e, '.')))->unique()
                    ->reject(fn ($e) => preg_match('/\.(png|jpe?g|gif|webp|svg)$|noreply|no-reply|example\.|sentry|wixpress|@2x|sponsor|benefit|partner|career|karriere|job|bewerbung|recruit|^hr@|datenschutz|privacy|gdpr|dpo@|invest|abuse|webmaster/', $e))
                    // personal addresses (firstname.lastname@, jdoe@) are not used
                    ->reject(fn ($e) => preg_match('/^[a-z]+\.[a-z]+@|^[a-z][a-z]{3,}@/', $e) && ! collect(self::PREFERRED)->contains(fn ($p) => str_starts_with($e, $p)));
                if ($emails->isEmpty()) {
                    continue;
                }
                // Prefer the brand's own domain and role addresses.
                $best = $emails->sortBy(function ($e) use ($host) {
                    [$local, $domain] = explode('@', $e, 2);
                    $own = str_ends_with($domain, $host) || str_ends_with($host, $domain) ? 0 : 100;
                    $rank = array_search(collect(self::PREFERRED)->first(fn ($p) => str_starts_with($local, $p)), self::PREFERRED, true);

                    return $own + ($rank === false ? 50 : $rank);
                })->first();
                if ($best) {
                    $brand->update(['contact_email' => $best, 'contact_source' => $base.$path]);
                    $this->line("{$brand->name}: {$best} ({$path})");
                    $found++;
                    break;
                }
            }
        }
        $this->info("Contacts found: {$found}");

        return self::SUCCESS;
    }
}
