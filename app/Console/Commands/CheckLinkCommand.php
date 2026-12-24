<?php

namespace App\Console\Commands;

use App\Services\LinkCompare\CatalogMatch;
use App\Services\LinkCompare\LinkException;
use App\Services\LinkCompare\PageExtractor;
use App\Services\LinkCompare\PageReader;
use App\Services\LinkCompare\PageText;
use Illuminate\Console\Command;

/** Shows what Claude reads from product pages; saves nothing. For checking quality before the feature is switched on. */
class CheckLinkCommand extends Command
{
    protected $signature = 'wasser:check-link {url* : product pages} {--text : show only the text that would be sent, without asking Claude}';

    protected $description = 'Read product pages like /compare does and print the result';

    public function handle(PageReader $reader, PageExtractor $extractor): int
    {
        foreach ($this->argument('url') as $url) {
            $this->info($url);
            try {
                $html = $reader->read($url)['html'];
                $text = PageText::fromHtml($html);
                $found = CatalogMatch::find($html, (string) preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)));
                $this->line('Im Katalog: '.($found ? $found->fullName().' (/products/'.$found->slug.')' : 'nicht sicher gefunden'));
                $this->line($this->option('text') ? $text
                    : json_encode($extractor->extract($text, $url), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            } catch (LinkException $e) {
                $this->error($e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
