<?php

namespace App\Filament\Resources\WaterRegions\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WaterRegionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('plz_prefix')
            ->columns([
                TextColumn::make('plz_prefix')->label('PLZ')->searchable()->sortable(),
                TextColumn::make('city')->label('Ort')->searchable(),
                TextColumn::make('supplier')->label('Versorger')->searchable()->toggleable(),
                TextColumn::make('hardness_max_dh')->label('Härte max °dH')->sortable(),
                TextColumn::make('nitrate_mg_l')->label('Nitrat')->toggleable(),
                TextColumn::make('measured_on')->label('Stand')->date('m/Y'),
                IconColumn::make('verified')->label('Geprüft')->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
