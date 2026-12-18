<?php

namespace App\Filament\Resources\Reviews\Tables;

use App\Models\Review;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product.name')->label('Produkt')->searchable(),
                TextColumn::make('author')->searchable(),
                TextColumn::make('rating')->formatStateUsing(fn ($state) => str_repeat('★', (int) $state))->sortable(),
                TextColumn::make('body')->label('Kommentar')->limit(80)->wrap(),
                TextColumn::make('status')->badge()->colors(['warning' => 'pending', 'success' => 'approved', 'danger' => 'rejected']),
                IconColumn::make('verified')->boolean(),
                TextColumn::make('helpful')->numeric()->sortable()->toggleable(),
                TextColumn::make('created_at')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'Neu', 'approved' => 'Freigegeben', 'rejected' => 'Abgelehnt']),
            ])
            ->recordActions([
                Action::make('approve')->label('Freigeben')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Review $r) => $r->status !== 'approved')
                    ->action(fn (Review $r) => $r->update(['status' => 'approved'])),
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
