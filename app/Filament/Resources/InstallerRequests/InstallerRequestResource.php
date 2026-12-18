<?php

namespace App\Filament\Resources\InstallerRequests;

use App\Filament\Resources\InstallerRequests\Pages\EditInstallerRequest;
use App\Filament\Resources\InstallerRequests\Pages\ListInstallerRequests;
use App\Filament\Resources\InstallerRequests\Schemas\InstallerRequestForm;
use App\Filament\Resources\InstallerRequests\Tables\InstallerRequestsTable;
use App\Models\InstallerRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class InstallerRequestResource extends Resource
{
    protected static ?string $model = InstallerRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static string|\UnitEnum|null $navigationGroup = 'Fachbetriebe';

    public static function getNavigationLabel(): string
    {
        return 'Anfragen';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = \App\Models\InstallerRequest::where('status', 'new')->count();

        return $n ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return InstallerRequestForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InstallerRequestsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInstallerRequests::route('/'),
            'edit' => EditInstallerRequest::route('/{record}/edit'),
        ];
    }
}
