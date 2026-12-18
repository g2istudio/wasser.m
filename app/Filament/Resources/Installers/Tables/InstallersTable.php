<?php

namespace App\Filament\Resources\Installers\Tables;

use App\Models\Installer;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InstallersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('city')->label('Stadt')->searchable(),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) { 'published' => 'success', 'rejected' => 'danger', default => 'warning' }),
                IconColumn::make('verified')->label('Geprüft')->boolean(),
                IconColumn::make('sample')->label('Muster')->boolean(),
                TextColumn::make('requests_count')->counts('requests')->label('Anfragen'),
                TextColumn::make('created_at')->label('Erstellt')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'Wartet', 'published' => 'Veröffentlicht', 'rejected' => 'Abgelehnt']),
            ])
            ->recordActions([
                Action::make('publish')->label('Freigeben')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Installer $r) => $r->status !== 'published')
                    ->action(fn (Installer $r) => $r->update(['status' => 'published', 'verified' => true])),
                Action::make('view')->label('Ansehen')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Installer $r) => '/professionals/'.$r->slug, true)
                    ->visible(fn (Installer $r) => $r->status === 'published'),
                EditAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
