<?php

namespace App\Filament\Resources\CrawlJobs\Tables;

use App\Models\CrawlJob;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class CrawlJobsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('source.name')->label('Quelle')->searchable(),
                TextColumn::make('status')->badge()
                    ->color(fn (?string $state) => match ($state) { 'done' => 'success', 'failed' => 'danger', 'running', 'queued' => 'warning', default => 'gray' }),
                TextColumn::make('created_at')->label('Eingereiht')->since()->sortable(),
                TextColumn::make('started_at')->label('Start')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('finished_at')->label('Ende')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['queued' => 'queued', 'running' => 'running', 'done' => 'done', 'failed' => 'failed']),
            ])
            ->recordActions([
                Action::make('log')->label('Log')->icon('heroicon-o-document-text')
                    ->modalSubmitAction(false)
                    ->modalContent(fn (CrawlJob $record) => new HtmlString(
                        '<pre style="white-space:pre-wrap;font-size:12px;max-height:60vh;overflow:auto">'
                        .e(json_encode(['command' => $record->command, 'stats' => $record->stats], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                        ."\n\n".e((string) $record->log).'</pre>')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ]);
    }
}
