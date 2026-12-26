<?php

namespace App\Filament\Resources\Reviews\Tables;

use App\Models\Review;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product.name')->label('Produkt')->searchable()->wrap()->description(fn (Review $r) => $r->product?->brand_name),
                TextColumn::make('author')->label('Name')->searchable()->wrap()
                    ->description(fn (Review $r) => $r->isExternal() ? 'Original: '.($r->source_author ?: 'ohne Namen') : null)
                    ->url(fn (Review $r) => $r->source_url, true),
                TextColumn::make('rating')->label('Sterne')->formatStateUsing(fn ($state) => str_repeat('★', (int) $state))->placeholder('ohne')->sortable(),
                TextColumn::make('body')->label('Kommentar')->formatStateUsing(fn ($state, Review $r) => $r->original_body ?: $state)->limit(220)->wrap()->grow()->searchable(),
                ImageColumn::make('photos_preview')->label('Fotos')->state(fn (Review $r) => $r->isExternal() ? $r->sourcePhotoUrls() : $r->photoUrls())
                    ->checkFileExistence(false)->imageHeight(56)->limit(3)->limitedRemainingText()
                    ->tooltip(fn (Review $r) => $r->sourcePhotoPaths() && ! $r->photo_permission ? 'Erscheinen erst, wenn die Erlaubnis eingetragen ist' : null),
                TextColumn::make('status')->badge()->colors(['warning' => 'pending', 'success' => 'approved', 'danger' => 'rejected']),
                IconColumn::make('verified')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('helpful')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->dateTime('d.m.Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'Neu', 'approved' => 'Freigegeben', 'rejected' => 'Abgelehnt']),
                TernaryFilter::make('source_url')->label('Herkunft')->nullable()->trueLabel('Von anderen Seiten')->falseLabel('Auf unserer Seite geschrieben'),
                SelectFilter::make('rating')->label('Sterne')->multiple()->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5']),
                Filter::make('photo_request')->label('Fotos ohne Erlaubnis')
                    ->query(fn (Builder $query) => $query->whereNotNull('source_photos')->where('photo_permission', false)),
            ])
            ->recordActions([
                Action::make('approve')->label('Freigeben')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Review $r) => $r->status !== 'approved')
                    ->action(fn (Review $r) => $r->update(['status' => 'approved'])),
                Action::make('photoPermission')->label('Fotos erlaubt')->icon('heroicon-o-camera')
                    ->visible(fn (Review $r) => $r->sourcePhotoPaths() && ! $r->photo_permission)
                    ->requiresConfirmation()->modalDescription('Hat der Verfasser der Veröffentlichung der Fotos zugestimmt?')
                    ->action(fn (Review $r) => $r->update(['photo_permission' => true])),
                Action::make('reject')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (Review $r) => $r->status !== 'rejected')
                    ->action(fn (Review $r) => $r->update(['status' => 'rejected'])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')->label('Freigeben')
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'approved'])),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
