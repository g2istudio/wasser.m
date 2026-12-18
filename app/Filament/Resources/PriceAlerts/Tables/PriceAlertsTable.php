<?php

namespace App\Filament\Resources\PriceAlerts\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PriceAlertsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('product.name')->label('Produkt')->searchable(),
                TextColumn::make('email')->label('E-Mail')->searchable(),
                TextColumn::make('target_price')->label('Zielpreis')->money('EUR')->sortable(),
                TextColumn::make('price_at_signup')->label('Preis bei Anmeldung')->money('EUR'),
                IconColumn::make('confirmed_at')->label('Bestätigt')->boolean()->getStateUsing(fn ($record) => (bool) $record->confirmed_at),
                TextColumn::make('notified_at')->label('Benachrichtigt')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('created_at')->label('Erstellt')->since()->sortable(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ]);
    }
}
