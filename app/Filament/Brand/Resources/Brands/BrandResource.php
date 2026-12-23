<?php

namespace App\Filament\Brand\Resources\Brands;

use App\Models\Brand;
use App\Support\BrandGrid;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/** Public profile of the account's own brands. The name stays with the admin: imports find the brand by it. */
class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static ?string $slug = 'brand-profile';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = false;

    public static function getModelLabel(): string
    {
        return __('Brand profile');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Brand profile');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('id', auth()->user()?->brandIds() ?? []);
    }

    public static function canViewAny(): bool
    {
        return (auth()->user()?->brandIds() ?? []) !== [];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return in_array((int) $record->id, auth()->user()?->brandIds() ?? [], true);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Brand profile'))->columns(2)->schema([
                Textarea::make('description_de')->label(__('Description in German'))->rows(5)->maxLength(3000)->columnSpanFull(),
                Textarea::make('description_en')->label(__('Description in English'))->rows(5)->maxLength(3000)->columnSpanFull(),
                TextInput::make('website')->label(__('Website'))->url()->rule('url:http,https')->maxLength(191),
                Select::make('country')->label(__('Country'))->searchable()
                    ->options(function (?Brand $record) {
                        $de = app()->getLocale() === 'de';
                        $all = collect(BrandGrid::COUNTRIES)->except('UK')->map(fn ($c) => $de ? $c[1] : ucwords($c[0]))->sort()->all();

                        // older entries are written out ("United States"): keep them selectable
                        return $all + ($record?->country ? [$record->country => $all[$record->country] ?? $record->country] : []);
                    }),
                TextInput::make('founded')->label(__('Founded in'))->integer()->minValue(1700)->maxValue((int) date('Y')),
            ]),
            Section::make(__('Logo'))->columns(2)->schema([
                Placeholder::make('current')->label(__('Current logo'))
                    ->content(fn (?Brand $record) => $record?->logo ? new HtmlString('<img src="'.e($record->logoUrl()).'" alt="" style="max-height:90px;max-width:100%;width:auto;object-fit:contain">') : '–'),
                FileUpload::make('new_logo')->label(__('Upload a new logo'))->disk('public')->directory('brand-uploads')->visibility('public')
                    ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->helperText(__('JPG, PNG or WebP, up to 4 MB.')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->paginated(false)->columns([
            TextColumn::make('name')->label(__('Brand')),
            TextColumn::make('website')->label(__('Website'))->placeholder('–'),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBrands::route('/'), 'edit' => Pages\EditBrand::route('/{record}/edit')];
    }
}
