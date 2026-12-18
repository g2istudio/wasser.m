<?php

namespace App\Filament\Resources\InstallerRequests\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InstallerRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Eingang')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('plz')->label('PLZ')->searchable(),
                TextColumn::make('need')->label('Anliegen'),
                TextColumn::make('installer.name')->label('Fachbetrieb')->placeholder('Vermittlung'),
                TextColumn::make('product.name')->label('Gerät')->toggleable(),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) { 'done' => 'success', 'spam' => 'danger', 'forwarded' => 'info', default => 'warning' }),
            ])
            ->filters([
                SelectFilter::make('status')->options(['new' => 'Neu', 'forwarded' => 'Weitergeleitet', 'done' => 'Erledigt', 'spam' => 'Spam']),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
