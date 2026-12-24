<?php

namespace App\Filament\Resources\Products\Tables;

use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->recordClasses(fn (Product $r) => $r->needs_check ? 'wm-needs-check' : null)
            ->columns([
                ImageColumn::make('image')->getStateUsing(fn (Product $r) => $r->imageUrl())->square(),
                TextColumn::make('name')->searchable()->sortable()->description(fn (Product $r) => $r->slug),
                TextColumn::make('brand_name')->label('Marke')->searchable()->sortable(),
                TextColumn::make('category_label')->label('Kategorie')->sortable()->toggleable(),
                TextColumn::make('price')->money(fn (Product $r) => $r->currency)->sortable(),
                TextColumn::make('status')->badge()->colors(['success' => Product::STATUS_PUBLISHED, 'warning' => Product::STATUS_REVIEW, 'info' => Product::STATUS_SUBMITTED])
                    ->formatStateUsing(fn (string $state) => Product::STATUS_LABELS[$state] ?? $state),
                TextColumn::make('needs_check')->label('Aus Besucher-Link')->badge()->color('warning')->toggleable()
                    ->state(fn (Product $r) => $r->needs_check ? 'Neu, bitte prüfen' : null),
                TextColumn::make('gate')->label('Zurückgehalten')->wrap()->toggleable()
                    ->state(fn (Product $r) => $r->status === Product::STATUS_PUBLISHED ? null : (implode(', ', app(\App\Services\PublishGate::class)->reasons($r)) ?: 'bereit')),
                TextColumn::make('missing')->label('Beim Hersteller anfragen')->toggleable()->badge()->color('warning')
                    ->state(fn (Product $r) => $r->missing_fields ? count($r->missing_fields).' Angaben' : null)
                    ->tooltip(fn (Product $r) => implode(', ', array_map(fn ($f) => \App\Support\MissingData::label($f), $r->missing_fields ?? []))),
                IconColumn::make('featured')->boolean()->toggleable(),
                TextColumn::make('updated_at')->dateTime('d.m.Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Product::STATUS_LABELS),
                \Filament\Tables\Filters\Filter::make('needs_check')->label('Nur ungeprüfte aus Links')->toggle()->query(fn ($query) => $query->where('needs_check', true)),
                SelectFilter::make('brand')->relationship('brand', 'name')->searchable(),
                SelectFilter::make('missing')->label('Fehlende Angabe')->options(\App\Support\MissingData::options())
                    ->query(fn ($query, array $data) => ($data['value'] ?? null) ? $query->whereJsonContains('missing_fields', $data['value']) : $query),
                \Filament\Tables\Filters\TernaryFilter::make('sources_checked_at')->label('Quellen geprüft')->nullable(),
            ])
            ->recordActions([
                Action::make('view')->label('Ansehen')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Product $r) => $r->url())->openUrlInNewTab(),
                Action::make('publish')->label('Veröffentlichen')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Product $r) => $r->status !== Product::STATUS_PUBLISHED)
                    ->action(fn (Product $r) => $r->update(['status' => Product::STATUS_PUBLISHED, 'review_note' => null])),
                Action::make('sendBack')->label('An die Marke zurück')->icon('heroicon-o-arrow-uturn-left')->color('warning')
                    ->visible(fn (Product $r) => $r->status === Product::STATUS_SUBMITTED)
                    ->schema([\Filament\Forms\Components\Textarea::make('note')->label('Was soll die Marke korrigieren?')->required()->maxLength(1000)])
                    ->action(fn (Product $r, array $data) => $r->update(['status' => Product::STATUS_DRAFT, 'review_note' => $data['note']])),
                ...\App\Filament\Resources\Products\LinkProductActions::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')->label('Veröffentlichen')->icon('heroicon-o-check')
                        ->action(fn (Collection $records) => $records->each->update(['status' => Product::STATUS_PUBLISHED])),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
