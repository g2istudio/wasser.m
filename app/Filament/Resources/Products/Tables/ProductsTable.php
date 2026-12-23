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
            ->columns([
                ImageColumn::make('image')->getStateUsing(fn (Product $r) => $r->imageUrl())->square(),
                TextColumn::make('name')->searchable()->sortable()->description(fn (Product $r) => $r->slug),
                TextColumn::make('brand_name')->label('Marke')->searchable()->sortable(),
                TextColumn::make('category_label')->label('Kategorie')->sortable()->toggleable(),
                TextColumn::make('price')->money(fn (Product $r) => $r->currency)->sortable(),
                TextColumn::make('status')->badge()->colors(['success' => Product::STATUS_PUBLISHED, 'warning' => Product::STATUS_REVIEW, 'info' => Product::STATUS_SUBMITTED])
                    ->formatStateUsing(fn (string $state) => Product::STATUS_LABELS[$state] ?? $state),
                TextColumn::make('gate')->label('Zurückgehalten')->wrap()->toggleable()
                    ->state(fn (Product $r) => $r->status === Product::STATUS_PUBLISHED ? null : (implode(', ', app(\App\Services\PublishGate::class)->reasons($r)) ?: 'bereit')),
                IconColumn::make('featured')->boolean()->toggleable(),
                TextColumn::make('updated_at')->dateTime('d.m.Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Product::STATUS_LABELS),
                SelectFilter::make('brand')->relationship('brand', 'name')->searchable(),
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
