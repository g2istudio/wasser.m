<?php

namespace App\Filament\Resources\CrawlSources\Tables;

use App\Models\CrawlSource;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Artisan;

class CrawlSourcesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('brand.name')->label('Marke')->searchable()->toggleable(),
                TextColumn::make('kind')->label('Typ')->badge(),
                TextColumn::make('url')->label('URL')->limit(40)->searchable()->toggleable(),
                TextColumn::make('frequency_hours')->label('Intervall h')->numeric()->sortable(),
                TextColumn::make('priority')->label('Prio')->numeric()->sortable(),
                IconColumn::make('active')->label('Aktiv')->boolean(),
                TextColumn::make('last_status')->label('Status')->badge()
                    ->color(fn (?string $state) => match ($state) { 'done' => 'success', 'failed' => 'danger', 'running', 'queued' => 'warning', default => 'gray' }),
                TextColumn::make('last_run_at')->label('Letzter Lauf')->since()->sortable(),
                TextColumn::make('next_run_at')->label('Nächster Lauf')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Typ')->options(['domain' => 'domain', 'sitemap' => 'sitemap', 'feed' => 'feed', 'product_url' => 'product_url', 'search' => 'search']),
                TernaryFilter::make('active')->label('Aktiv'),
            ])
            ->recordActions([
                Action::make('queue')->label('Jetzt starten')->icon('heroicon-o-play')
                    ->action(function (CrawlSource $record) {
                        Artisan::call('wasser:schedule-crawls', ['--source' => $record->id]);
                        Notification::make()->title('Job eingereiht')->success()->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
