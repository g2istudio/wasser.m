<x-filament-panels::page>
    @php
        $box = 'border:1px solid rgba(128,128,128,.25);border-radius:12px;padding:16px;';
        $th = 'text-align:left;padding:6px 8px;font-weight:600;font-size:12px;opacity:.7;border-bottom:1px solid rgba(128,128,128,.25);';
        $td = 'padding:6px 8px;font-size:13px;border-bottom:1px solid rgba(128,128,128,.12);vertical-align:top;';
        $badge = fn ($color) => "display:inline-block;padding:1px 8px;border-radius:999px;font-size:12px;font-weight:600;background:{$color}22;color:{$color};";
        $statusColor = ['running' => '#2563eb', 'queued' => '#6b7280', 'done' => '#16a34a', 'failed' => '#dc2626',
                        'ready' => '#16a34a', 'crawling' => '#2563eb', 'empty' => '#9ca3af', 'approved' => '#7c3aed', 'declined' => '#dc2626'];
        $statusLabel = ['running' => 'läuft', 'queued' => 'wartet', 'done' => 'fertig', 'failed' => 'Fehler',
                        'ready' => 'fertig', 'crawling' => 'in Arbeit', 'empty' => 'leer', 'approved' => 'bestätigt', 'declined' => 'abgelehnt'];
    @endphp

    <div wire:poll.5s style="display:grid;gap:16px;">
        @if($aiBlocked)
            <div style="{{ $box }}border-color:#d97706;color:#d97706;">KI (Gemini) nicht verfügbar, Agent arbeitet nur mit Regeln: {{ $aiBlocked }}</div>
        @endif
        @if($searchBlocked)
            <div style="{{ $box }}border-color:#dc2626;color:#dc2626;">Suche pausiert: {{ $searchBlocked }}</div>
        @endif
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;">
            <div style="{{ $box }}"><div style="font-size:12px;opacity:.7">Läuft gerade</div><div style="font-size:28px;font-weight:700">{{ $running->count() }}</div></div>
            <div style="{{ $box }}"><div style="font-size:12px;opacity:.7">In der Warteschlange</div><div style="font-size:28px;font-weight:700">{{ $queuedCount }}</div></div>
            <div style="{{ $box }}"><div style="font-size:12px;opacity:.7">Erledigt (1 Std.)</div><div style="font-size:28px;font-weight:700">{{ $doneLastHour }}@if($failedLastHour)<span style="font-size:14px;color:#dc2626"> · {{ $failedLastHour }} Fehler</span>@endif</div></div>
            <div style="{{ $box }}"><div style="font-size:12px;opacity:.7">Neue Karten zur Prüfung (heute)</div><div style="font-size:28px;font-weight:700">{{ $reviewToday }}<span style="font-size:14px;opacity:.6"> / {{ $reviewTotal }} gesamt</span></div></div>
        </div>

        <div style="{{ $box }}">
            <div style="font-weight:700;margin-bottom:8px">Was der Agent jetzt macht</div>
            @forelse ($running as $job)
                <div style="display:flex;gap:10px;align-items:center;padding:6px 0;border-bottom:1px solid rgba(128,128,128,.12)">
                    <span style="{{ $badge('#2563eb') }}">● läuft</span>
                    <span style="font-size:14px">{{ \App\Filament\Pages\AgentLive::describe($job) }}</span>
                    <span style="margin-left:auto;font-size:12px;opacity:.7">seit {{ $job->started_at?->diffForHumans(null, true) ?? '–' }} · #{{ $job->id }}</span>
                </div>
            @empty
                <div style="font-size:13px;opacity:.7">Gerade keine Aufgabe. Der Agent prüft alle paar Sekunden die Warteschlange.</div>
            @endforelse
        </div>

        @if ($batch)
            <div style="{{ $box }}">
                @php $ready = $companies->where('status', 'ready')->count(); @endphp
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
                    <div style="font-weight:700">Partie {{ $batch->number }}</div>
                    <span style="{{ $badge($batch->status === 'ready' ? '#16a34a' : '#2563eb') }}">{{ $batch->status === 'ready' ? 'bereit zur Bestätigung' : ($batch->status === 'approved' ? 'bestätigt' : 'in Arbeit') }}</span>
                    <span style="margin-left:auto;font-size:13px">{{ $ready }} / {{ $batchSize }} Firmen mit Produkten</span>
                </div>
                <div style="height:8px;border-radius:999px;background:rgba(128,128,128,.2);overflow:hidden;margin-bottom:12px">
                    <div style="height:100%;width:{{ min(100, $batchSize ? round($ready / $batchSize * 100) : 0) }}%;background:#16a34a"></div>
                </div>
                <table style="width:100%;border-collapse:collapse">
                    <thead><tr><th style="{{ $th }}">Firma</th><th style="{{ $th }}">Status</th><th style="{{ $th }}">Karten</th><th style="{{ $th }}">Ersatzfilter</th><th style="{{ $th }}">Kontakte</th><th style="{{ $th }}">Land</th></tr></thead>
                    <tbody>
                    @foreach ($companies as $company)
                        <tr>
                            <td style="{{ $td }}">{{ $company->name }} <span style="opacity:.5;font-size:12px">{{ $company->domain }}</span></td>
                            <td style="{{ $td }}"><span style="{{ $badge($statusColor[$company->status] ?? '#6b7280') }}">{{ $statusLabel[$company->status] ?? $company->status }}</span></td>
                            <td style="{{ $td }}">{{ $company->products_count ?? 0 }}</td>
                            <td style="{{ $td }}">{{ $company->filters_count ?? 0 }}</td>
                            <td style="{{ $td }}">{{ $company->contacts_count ?? 0 }}</td>
                            <td style="{{ $td }}">{{ $company->country ?? '–' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:16px;">
            <div style="{{ $box }}">
                <div style="font-weight:700;margin-bottom:8px">Zuletzt erledigt</div>
                <table style="width:100%;border-collapse:collapse">
                    <tbody>
                    @forelse ($recent as $job)
                        <tr>
                            <td style="{{ $td }}"><span style="{{ $badge($statusColor[$job->status] ?? '#6b7280') }}">{{ $statusLabel[$job->status] ?? $job->status }}</span></td>
                            <td style="{{ $td }}">{{ \App\Filament\Pages\AgentLive::describe($job) }}<div style="font-size:12px;opacity:.7">{{ \App\Filament\Pages\AgentLive::summary($job->stats) }}</div></td>
                            <td style="{{ $td }};white-space:nowrap;font-size:12px;opacity:.7">{{ $job->finished_at?->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr><td style="{{ $td }}">Noch nichts.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div style="{{ $box }}">
                <div style="font-weight:700;margin-bottom:8px">Als Nächstes ({{ $queuedCount }})</div>
                <table style="width:100%;border-collapse:collapse">
                    <tbody>
                    @forelse ($queued as $job)
                        <tr><td style="{{ $td }}">{{ \App\Filament\Pages\AgentLive::describe($job) }}</td><td style="{{ $td }};font-size:12px;opacity:.6">#{{ $job->id }}</td></tr>
                    @empty
                        <tr><td style="{{ $td }}">Warteschlange leer.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div style="font-size:12px;opacity:.6">Aktualisiert sich alle 5 Sekunden · {{ now()->timezone('Europe/Berlin')->format('H:i:s') }} (Berlin)</div>
    </div>
</x-filament-panels::page>
