<?php

namespace App\Filament\Pages;

use App\Models\CompanyCandidate;
use App\Models\CrawlJob;
use App\Models\DiscoveryBatch;
use App\Models\Product;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Live view of the parsing agent: what runs now, the queue, recent results and the current batch. */
class AgentLive extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    protected static ?int $navigationSort = -20;

    protected static ?string $title = 'Agent live';

    protected static ?string $slug = 'agent-live';

    protected string $view = 'filament.pages.agent-live';

    public static function getNavigationLabel(): string
    {
        return 'Agent live';
    }

    public static function getNavigationBadge(): ?string
    {
        $running = CrawlJob::where('status', 'running')->count();

        return $running ? (string) $running : null;
    }

    public static function describe(CrawlJob $job): string
    {
        $command = (array) $job->command;
        $labels = [
            'discover' => 'Website durchsuchen',
            'process-pending' => 'Produktseiten auslesen',
            'contacts' => 'Kontakte sammeln',
            'discover-brands' => 'Neue Firmen suchen',
            'vet-companies' => 'Firmen prüfen',
            'documents' => 'Broschüren und Anleitungen lesen',
            'publish' => 'Karten senden',
        ];
        $label = $labels[$command[0] ?? ''] ?? ($command[0] ?? '?');
        $target = $job->source?->name;
        if (! $target) {
            foreach (['--domain', '--brand', '--query', '--domains'] as $flag) {
                $i = array_search($flag, $command, true);
                if ($i !== false && isset($command[$i + 1])) {
                    $target = $command[$i + 1];
                    break;
                }
            }
        }

        return trim($label.($target ? ': '.$target : ''));
    }

    public static function summary(?array $stats): string
    {
        $stats = (array) $stats;
        $parts = [];
        foreach ([
            'found' => 'Seiten auf der Website', 'already_known' => 'schon bekannt', 'discovered' => 'neu eingereiht',
            'left' => 'noch nicht eingereiht', 'processed' => 'ausgelesen', 'created' => 'neue Karten',
            'updated' => 'aktualisiert', 'remaining' => 'übrig', 'published' => 'gesendet',
            'checked' => 'Geräte geprüft', 'documents' => 'Dokumente', 'facts' => 'Angaben daraus',
        ] as $key => $label) {
            if (isset($stats[$key]) && is_numeric($stats[$key]) && (int) $stats[$key] > 0) {
                $parts[] = $stats[$key].' '.$label;
            }
        }
        if (! empty($stats['contacts']) && is_array($stats['contacts'])) {
            $parts[] = count($stats['contacts']).' Kontakte';
        }
        if (! empty($stats['brands']) && is_array($stats['brands'])) {
            $parts[] = count($stats['brands']).' Firmen';
        }

        return implode(', ', $parts) ?: '–';
    }

    protected function getViewData(): array
    {
        $batch = DiscoveryBatch::orderByDesc('id')->first();

        return [
            'running' => CrawlJob::with('source')->where('status', 'running')->orderBy('started_at')->get(),
            'queuedCount' => CrawlJob::where('status', 'queued')->count(),
            'queued' => CrawlJob::with('source')->where('status', 'queued')->orderBy('id')->limit(8)->get(),
            'recent' => CrawlJob::with('source')->whereIn('status', ['done', 'failed'])->orderByDesc('finished_at')->limit(15)->get(),
            'batch' => $batch,
            'companies' => $batch ? CompanyCandidate::where('discovery_batch_id', $batch->id)
                ->orderByRaw("CASE status WHEN 'ready' THEN 0 WHEN 'crawling' THEN 1 ELSE 2 END")->orderBy('name')->get() : collect(),
            'reviewToday' => Product::where('status', Product::STATUS_REVIEW)->where('created_at', '>=', now()->startOfDay())->count(),
            'reviewTotal' => Product::where('status', Product::STATUS_REVIEW)->count(),
            'doneLastHour' => CrawlJob::whereIn('status', ['done', 'failed'])->where('finished_at', '>=', now()->subHour())->count(),
            'failedLastHour' => CrawlJob::where('status', 'failed')->where('finished_at', '>=', now()->subHour())->count(),
            'batchSize' => (int) config('wasser.discovery.batch_size'),
            'searchBlocked' => \App\Services\CompanyDiscovery::searchBlocked(),
            'aiBlocked' => \Illuminate\Support\Facades\Cache::get('discovery.ai_blocked'),
        ];
    }
}
