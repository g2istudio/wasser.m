<?php

namespace App\Filament\Resources\ProductDrafts\Tables;

use App\Models\ProductDraft;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class ProductDraftsTable
{
    public static function diff(ProductDraft $d): HtmlString
    {
        $fmt = function ($v) {
            if (is_array($v)) {
                return collect($v)->map(fn ($x, $k) => e($k).': '.e(is_scalar($x) ? (string) $x : json_encode($x, JSON_UNESCAPED_UNICODE)))->implode('<br>');
            }

            return e((string) $v);
        };
        $rows = collect($d->changes)->map(function ($pair, $field) use ($fmt) {
            [$old, $new] = $pair;
            if (is_array($old) || is_array($new)) {
                $old = (array) $old;
                $new = (array) $new;
                $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
                $lines = collect($keys)->filter(fn ($k) => json_encode($old[$k] ?? null) !== json_encode($new[$k] ?? null))
                    ->map(fn ($k) => '<b>'.e($k).'</b>: <span style="color:#b91c1c;text-decoration:line-through">'.$fmt($old[$k] ?? '—').'</span> → <span style="color:#047857">'.$fmt($new[$k] ?? '—').'</span>')
                    ->implode('<br>');

                return '<div><b>'.e($field).'</b><br>'.$lines.'</div>';
            }

            return '<div><b>'.e($field).'</b>: <span style="color:#b91c1c;text-decoration:line-through">'.$fmt($old ?? '—').'</span> → <span style="color:#047857">'.$fmt($new).'</span></div>';
        })->implode('');

        return new HtmlString('<div style="font-size:12px;line-height:1.5;white-space:normal">'.$rows.'</div>');
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product.name')->label('Produkt')->description(fn (ProductDraft $d) => $d->product?->brand_name)->searchable(),
                TextColumn::make('changes')->label('Änderungen (alt → neu)')->getStateUsing(fn (ProductDraft $d) => self::diff($d))->html()->wrap(),
                TextColumn::make('source')->label('Von')->badge()->color('gray')
                    ->formatStateUsing(fn (ProductDraft $record) => $record->source === 'brand' ? 'Marke: '.($record->user?->email ?? '–') : 'Agent'),
                TextColumn::make('status')->badge()->colors(['warning' => 'pending', 'success' => 'applied', 'gray' => 'rejected']),
                TextColumn::make('created_at')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('source')->label('Von')->options(['agent' => 'Agent', 'brand' => 'Marke']),
                SelectFilter::make('status')->options(['pending' => 'Offen', 'applied' => 'Übernommen', 'rejected' => 'Verworfen'])->default('pending'),
            ])
            ->recordActions([
                Action::make('apply')->label('Übernehmen')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (ProductDraft $d) => $d->status === 'pending')
                    ->action(fn (ProductDraft $d) => $d->apply()),
                Action::make('reject')->label('Verwerfen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (ProductDraft $d) => $d->status === 'pending')
                    ->action(fn (ProductDraft $d) => $d->reject()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('apply')->label('Alle übernehmen')
                        ->action(fn (Collection $records) => $records->where('status', 'pending')->each->apply()),
                    BulkAction::make('reject')->label('Alle verwerfen')
                        ->action(fn (Collection $records) => $records->where('status', 'pending')->each->reject()),
                ]),
            ]);
    }
}
