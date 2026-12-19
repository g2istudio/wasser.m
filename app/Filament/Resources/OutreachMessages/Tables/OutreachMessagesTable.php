<?php

namespace App\Filament\Resources\OutreachMessages\Tables;

use App\Models\OutreachMessage;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class OutreachMessagesTable
{
    public static function configure(Table $table): Table
    {
        $approve = function (OutreachMessage $r) {
            if (in_array($r->status, ['draft', 'failed'], true)) {
                $r->update(['status' => 'approved']);
            }
        };

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('brand.name')->label('Marke')->searchable(),
                TextColumn::make('to_email')->label('An')->searchable(),
                TextColumn::make('kind')->label('Art')->badge(),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'sent' => 'info', 'replied' => 'success', 'failed' => 'danger', 'approved' => 'warning', default => 'gray' }),
                TextColumn::make('missing')->label('Modelle')->formatStateUsing(fn ($state, $record) => count($record->missing ?? [])),
                TextColumn::make('sent_at')->label('Gesendet')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('replied_at')->label('Antwort')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['draft' => 'Entwurf', 'approved' => 'Freigegeben', 'sent' => 'Gesendet', 'replied' => 'Beantwortet', 'failed' => 'Fehler', 'cancelled' => 'Abgebrochen']),
            ])
            ->recordActions([
                Action::make('approve')->label('Freigeben')->icon('heroicon-o-paper-airplane')->color('success')
                    ->visible(fn (OutreachMessage $r) => in_array($r->status, ['draft', 'failed'], true))
                    ->requiresConfirmation()
                    ->modalDescription(fn () => config('wasser.outreach.enabled') ? 'Die Nachricht wird beim nächsten Versandlauf gesendet.' : 'Versand ist noch deaktiviert (WASSER_OUTREACH_ENABLED). Die Nachricht wird gesendet, sobald er aktiviert ist.')
                    ->action(function (OutreachMessage $r) use ($approve) {
                        $approve($r);
                        Notification::make()->title('Freigegeben')->success()->send();
                    }),
                Action::make('cancel')->label('Verwerfen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (OutreachMessage $r) => in_array($r->status, ['draft', 'approved', 'failed'], true))
                    ->action(fn (OutreachMessage $r) => $r->update(['status' => 'cancelled'])),
                EditAction::make()->visible(fn (OutreachMessage $r) => in_array($r->status, ['draft', 'approved', 'failed', 'sent', 'replied'], true)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approveAll')->label('Freigeben')->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->each($approve)),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
