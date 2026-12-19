<?php

namespace App\Filament\Resources\DiscoveryBatches\RelationManagers;

use App\Models\CompanyCandidate;
use App\Services\CompanyDiscovery;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CompaniesRelationManager extends RelationManager
{
    protected static string $relationship = 'companies';

    protected static ?string $title = 'Firmen';

    public static function statusLabel(?string $s): string
    {
        return match ($s) {
            'crawling' => 'Wird gesammelt', 'ready' => 'Bereit', 'empty' => 'Keine Systeme', 'approved' => 'Freigegeben',
            'declined' => 'Ausgeschlossen', default => (string) $s,
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')->label('Firma')->weight('bold')->searchable()
                    ->description(fn (CompanyCandidate $r) => $r->domain),
                TextColumn::make('country')->label('Land'),
                TextColumn::make('kind')->label('Typ')->badge(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => self::statusLabel($state))
                    ->color(fn ($state) => match ($state) { 'ready' => 'warning', 'approved' => 'success', 'declined', 'empty' => 'danger', default => 'gray' }),
                TextColumn::make('products_count')->label('Systeme'),
                TextColumn::make('filters_count')->label('Ersatzfilter'),
                TextColumn::make('contacts_count')->label('Kontakte'),
            ])
            ->recordActions([
                Action::make('site')->label('Website')->icon('heroicon-o-globe-alt')
                    ->url(fn (CompanyCandidate $r) => $r->url())->openUrlInNewTab(),
                Action::make('products')->label('Systeme ansehen')->icon('heroicon-o-eye')
                    ->visible(fn (CompanyCandidate $r) => (bool) $r->brand_id)
                    ->url(fn (CompanyCandidate $r) => url('/admin/brands/'.$r->brand_id.'/edit')),
                Action::make('approveOne')->label('Freigeben')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (CompanyCandidate $r) => $r->status === 'ready')
                    ->requiresConfirmation()
                    ->action(function (CompanyCandidate $r) {
                        $n = app(CompanyDiscovery::class)->approveCompany($r);
                        Notification::make()->title("{$r->name}: {$n} Systeme veröffentlicht")->success()->send();
                    }),
                Action::make('decline')->label('Ausschließen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (CompanyCandidate $r) => in_array($r->status, ['crawling', 'ready', 'empty'], true))
                    ->requiresConfirmation()
                    ->modalDescription('Die Firma bleibt verborgen, ihre Systeme werden nicht veröffentlicht. Eine andere Firma rückt in die Partie nach.')
                    ->action(fn (CompanyCandidate $r) => app(CompanyDiscovery::class)->declineCompany($r)),
            ]);
    }
}
