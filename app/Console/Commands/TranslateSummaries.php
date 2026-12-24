<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;

/** English product descriptions: lists what is missing, takes a file with translations. German texts are never changed. */
class TranslateSummaries extends Command
{
    protected $signature = 'wasser:translations {file? : JSON {"slug": "English text"} to import} {--missing= : print up to this many untranslated texts as JSON}
        {--after= : with --missing, start after this slug} {--dry-run : check the file only}';

    protected $description = 'Export untranslated product descriptions and import their English version';

    public function handle(): int
    {
        if (! $this->argument('file')) {
            $open = Product::published()->whereNotNull('summary')->where('summary', '!=', '')->orderBy('slug')
                ->when($this->option('after'), fn ($q, $slug) => $q->where('slug', '>', $slug))->get()->filter(fn (Product $p) => $p->englishSummary() === null);
            if ($this->option('missing') !== null) {
                $this->line(json_encode($open->take((int) $this->option('missing'))->pluck('summary', 'slug'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT));
            } else {
                $this->info($open->count().' texts without a current English version.');
            }

            return self::SUCCESS;
        }
        $rows = json_decode((string) @file_get_contents($this->argument('file')), true);
        if (! is_array($rows)) {
            $this->error('Not a JSON file.');

            return self::FAILURE;
        }
        $done = $refused = 0;
        foreach ($rows as $slug => $text) {
            $product = Product::where('slug', $slug)->first();
            $text = is_string($text) ? trim(preg_replace('/\s+/u', ' ', strip_tags($text))) : '';
            if ($reason = ! $product || ! $product->summary ? 'no such text' : self::problem($product->summary, $text)) {
                $this->warn("{$slug}: {$reason}");
                $refused++;

                continue;
            }
            if (! $this->option('dry-run')) {
                Product::withoutEvents(fn () => $product->forceFill(['summary_en' => $text, 'summary_en_of' => md5($product->summary)])->saveQuietly());
            }
            $done++;
        }
        $this->info("{$done} imported, {$refused} refused".($this->option('dry-run') ? ' (dry run)' : '').'.');

        return self::SUCCESS;
    }

    /** Why a translation cannot be right: another length, German left in it, or a number of the original missing or added. */
    public static function problem(string $de, string $en): ?string
    {
        $ratio = mb_strlen($en) / max(1, mb_strlen($de));
        if ($ratio < 0.5 || $ratio > 1.7) {
            return 'length does not fit';
        }
        if (preg_match_all('/\b(?:und|oder|mit|für|wird|werden|eine|einen|nicht|auch|durch|ist|sind)\b/iu', $en) > 1) {
            return 'still German';
        }
        $numbers = function (string $text) {
            preg_match_all('/\d+/', preg_replace('/(?<=\d)(?:[.,\x{00A0}\x{202F}](?=\d)| (?=\d{3}(?!\d)))/u', '', $text), $m);
            $all = array_values(array_unique(array_map(fn ($n) => ltrim($n, '0') ?: '0', $m[0])));
            sort($all);

            return $all;
        };
        [$a, $b] = [$numbers($de), $numbers($en)];

        return $a === $b ? null : 'numbers differ: '.implode(' ', array_merge(array_map(fn ($n) => '-'.$n, array_diff($a, $b)), array_map(fn ($n) => '+'.$n, array_diff($b, $a))));
    }
}
