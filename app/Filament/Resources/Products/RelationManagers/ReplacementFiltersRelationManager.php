<?php

namespace App\Filament\Resources\Products\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use App\Models\ReplacementFilter;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ReplacementFiltersRelationManager extends RelationManager
{
    protected static string $relationship = 'careItems';

    protected static ?string $title = 'Wechselfilter und Ersatzteile';

    private const KINDS = [ReplacementFilter::KIND_FILTER => 'Filter / Verbrauchsmaterial', ReplacementFilter::KIND_PART => 'Ersatzteil'];

    public function form(Schema $schema): Schema
    {
        $types = array_keys(ReplacementFilter::TYPES);

        return $schema
            ->components([
                Select::make('kind')->label('Art')->options(self::KINDS)->required()->default(ReplacementFilter::KIND_FILTER),
                TextInput::make('name')->required(),
                TextInput::make('model_number')->label('Artikelnummer'),
                TextInput::make('filter_type')->label('Typ')->datalist($types),
                TextInput::make('lifetime_months')->label('Wechsel nach (Monate)')->numeric()->minValue(0.1),
                TextInput::make('lifetime_min_months')->label('frühestens nach (Monate)')->numeric()->minValue(0.1)
                    ->helperText('Nur bei einer Spanne, z. B. 6 bis 12 Monate.'),
                TextInput::make('capacity_liters')->label('Kapazität (Liter)')->numeric(),
                TextInput::make('price')->label('Preis')->numeric()->minValue(0),
                TextInput::make('currency')->label('Währung')->required()->default('EUR')->maxLength(3),
                TextInput::make('pack_size')->label('Stück pro Packung')->numeric()->integer()->minValue(1)->default(1)->required(),
                TextInput::make('source_url')->label('Link zum Kaufen')->url(),
                TextInput::make('image')->label('Foto')->helperText('Link zum Foto. Es wird beim nächsten Lauf auf unseren Server geladen.'),
                Toggle::make('counts')->label('In die Jahreskosten einrechnen')->default(true),
                Toggle::make('visible')->label('Auf der Website zeigen')->default(true),
                Hidden::make('origin')->default('manual'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('kind')->label('Art')->badge()->formatStateUsing(fn ($state) => self::KINDS[$state] ?? $state),
                TextColumn::make('name')->searchable()->wrap(),
                TextColumn::make('model_number')->label('Artikelnummer')->searchable(),
                TextColumn::make('filter_type')->label('Typ')->searchable(),
                TextColumn::make('interval')->label('Wechsel')->state(fn (ReplacementFilter $r) => $r->interval()),
                TextColumn::make('price')->label('Preis')->state(fn (ReplacementFilter $r) => $r->priceLabel())->sortable(),
                IconColumn::make('counts')->label('Jahreskosten')->boolean(),
                IconColumn::make('visible')->label('Sichtbar')->boolean(),
                TextColumn::make('source_url')->label('Link')->limit(30)->toggleable(),
                TextColumn::make('checked_at')->label('Geprüft am')->date('d.m.Y')->toggleable(),
                TextColumn::make('origin')->label('Herkunft')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
