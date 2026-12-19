<?php

namespace App\Filament\Resources\Brands\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Admin-only. Never rendered on the public site. */
class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Kontakte (nur Admin)';

    public const KINDS = ['general' => 'Allgemein', 'sales' => 'Vertrieb', 'b2b' => 'Händler/B2B', 'press' => 'Presse',
        'support' => 'Service', 'management' => 'Geschäftsführung', 'other' => 'Sonstiges'];

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name'),
            TextInput::make('role')->label('Funktion'),
            TextInput::make('email')->email(),
            TextInput::make('phone')->label('Telefon')->tel(),
            Select::make('kind')->label('Art')->options(self::KINDS)->default('general'),
            TextInput::make('source_url')->label('Quelle')->url(),
            Textarea::make('notes')->label('Notizen')->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->columns([
                TextColumn::make('name')->placeholder('–')->description(fn (\App\Models\BrandContact $r) => $r->role),
                TextColumn::make('email')->copyable()->placeholder('–'),
                TextColumn::make('phone')->label('Telefon')->copyable()->placeholder('–'),
                TextColumn::make('kind')->label('Art')->badge()->formatStateUsing(fn ($state) => self::KINDS[$state] ?? $state),
                TextColumn::make('source_url')->label('Quelle')->limit(40)->url(fn (\App\Models\BrandContact $r) => $r->source_url)->openUrlInNewTab(),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
