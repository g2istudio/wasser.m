<?php

namespace App\Filament\Resources\LinkChecks;

use App\Filament\Resources\LinkChecks\Pages\ListLinkChecks;
use App\Filament\Resources\Products\ProductResource;
use App\Models\LinkCheck;
use App\Services\LinkCompare\LinkPublisher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** Links visitors pasted on /compare: what was read, what went live, what is held back and why. */
class LinkCheckResource extends Resource
{
    protected static ?string $model = LinkCheck::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    protected static ?string $navigationLabel = 'Geprüfte Links';

    protected static ?string $modelLabel = 'Link';

    protected static ?string $pluralModelLabel = 'Geprüfte Links';

    public const ERRORS = [
        'unsafe' => 'Gefährlich oder verdächtig', 'off_topic' => 'Nicht unser Thema', 'no_product' => 'Keine einzelne Produktseite',
        'blocked' => 'Seite lässt uns nicht hinein', 'unreachable' => 'Nicht erreichbar', 'not_found' => 'Seite gibt es nicht', 'not_a_page' => 'Keine Webseite',
        'too_large' => 'Seite zu groß', 'empty' => 'Kein lesbarer Text', 'busy' => 'Zu lange gewartet', 'failed' => 'Technischer Fehler',
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = LinkCheck::waiting()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Zurückgehalten, wartet auf Entscheidung';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('host')->label('Seite')->searchable()->description(fn (LinkCheck $r) => \Illuminate\Support\Str::limit($r->url, 70)),
                TextColumn::make('name')->label('Gelesen als')->wrap()->state(fn (LinkCheck $r) => trim(($r->data['brand'] ?? '').' '.($r->data['model'] ?? '')) ?: null),
                TextColumn::make('result')->label('Ergebnis')->badge()->state(fn (LinkCheck $r) => self::result($r)[0])->color(fn (LinkCheck $r) => self::result($r)[1]),
                TextColumn::make('hold_reasons')->label('Zurückgehalten, weil')->wrap()->listWithLineBreaks(),
                TextColumn::make('requests')->label('Anfragen')->sortable()->toggleable(),
                TextColumn::make('tokens')->label('Tokens')->toggleable(isToggledHiddenByDefault: true)->state(fn (LinkCheck $r) => $r->input_tokens.' / '.$r->output_tokens),
                TextColumn::make('created_at')->label('Wann')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                Filter::make('waiting')->label('Nur wartende')->toggle()->query(fn (Builder $query) => $query->waiting()),
                Filter::make('failed')->label('Nur Fehler')->toggle()->query(fn (Builder $query) => $query->where('status', 'failed')),
            ])
            ->recordActions([
                Action::make('details')->label('Angaben')->icon('heroicon-o-magnifying-glass')->visible(fn (LinkCheck $r) => (bool) $r->data)
                    ->modalHeading(fn (LinkCheck $r) => $r->host)->modalContent(fn (LinkCheck $r) => self::details($r))->modalSubmitAction(false)->modalCancelActionLabel('Schließen'),
                Action::make('take')->label('Als Produkt übernehmen')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                    ->modalDescription('Das Produkt wird mit diesen Angaben veröffentlicht. Danach öffnet sich das Formular, um Foto und Text zu ergänzen.')
                    ->visible(fn (LinkCheck $r) => self::isWaiting($r) && ($r->data['brand'] ?? '') !== '' && ($r->data['model'] ?? '') !== '')
                    ->action(fn (LinkCheck $r) => redirect(ProductResource::getUrl('edit', ['record' => app(LinkPublisher::class)->create($r, false)]))),
                Action::make('drop')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (LinkCheck $r) => self::isWaiting($r))
                    ->action(fn (LinkCheck $r) => $r->update(['decision' => 'rejected'])),
                Action::make('product')->label('Produkt')->icon('heroicon-o-arrow-right')->visible(fn (LinkCheck $r) => (bool) ($r->product_id ?? $r->match_product_id))
                    ->url(fn (LinkCheck $r) => ProductResource::getUrl('edit', ['record' => $r->product_id ?? $r->match_product_id])),
            ]);
    }

    /** What was read and the passage of the page that proves it. */
    public static function details(LinkCheck $check): HtmlString
    {
        $d = $check->data ?? [];
        $values = ['Marke' => $d['brand'] ?? '', 'Modell' => $d['model'] ?? '', 'Kategorie' => $d['category'] ?? '',
            'price' => isset($d['price']) ? (($d['price_from'] ?? false) ? 'ab ' : '').$d['price'].' '.$d['currency'] : ''] + ($d['facts'] ?? []);
        foreach ($d['removes'] ?? [] as $key => $rate) {
            $values[\App\Support\Removal::SUBSTANCES[$key][0] ?? $key] = $rate !== '' ? $rate : 'wird reduziert';
        }
        foreach ($d['filters'] ?? [] as $i => $f) {
            $values['Ersatzfilter '.($i + 1)] = $f['name'].($f['months'] ? ', alle '.$f['months'].' Monate' : '').($f['price'] ? ', '.$f['price'].' '.$d['currency'] : '');
        }
        $rows = collect($values)->filter(fn ($v) => $v !== '')->map(fn ($v, $k) => '<tr style="border-top:1px solid #8884"><td style="padding:6px 12px 6px 0;vertical-align:top"><b>'.e($k === 'price' ? 'Preis' : $k).'</b></td>'
            .'<td style="padding:6px 12px 6px 0;vertical-align:top">'.e($v).'</td><td style="padding:6px 0;vertical-align:top;opacity:.7">'.e($d['quotes'][$k] ?? '').'</td></tr>')->implode('');

        return new HtmlString('<div style="font-size:13px;line-height:1.5;overflow-wrap:anywhere"><p>Gelesen von: <b>'.e($check->url).'</b></p>'
            .'<table style="width:100%;margin-top:10px;text-align:left"><tr><th>Angabe</th><th>Wert</th><th>So steht es auf der Seite</th></tr>'.$rows.'</table></div>');
    }

    private static function isWaiting(LinkCheck $r): bool
    {
        return $r->status === 'done' && ! $r->decision && ! $r->product_id && ! $r->match_product_id;
    }

    /** @return array{0:string,1:string} label and colour */
    private static function result(LinkCheck $r): array
    {
        return match (true) {
            $r->status === 'failed' => [self::ERRORS[$r->error] ?? 'Fehler', $r->error === 'unsafe' ? 'danger' : 'gray'],
            $r->status !== 'done' => ['Läuft', 'info'],
            $r->decision === 'approved' => ['Freigegeben', 'success'],
            $r->decision === 'rejected' => ['Abgelehnt', 'gray'],
            $r->decision === 'duplicate' => ['Dublette', 'gray'],
            (bool) $r->product_id => ['Veröffentlicht, zu prüfen', 'warning'],
            (bool) $r->match_product_id => ['Schon im Katalog', 'success'],
            default => ['Zurückgehalten', 'warning'],
        };
    }

    public static function getPages(): array
    {
        return ['index' => ListLinkChecks::route('/')];
    }
}
