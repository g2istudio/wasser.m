<?php

namespace App\Filament\Brand\Resources\Products;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\BrandCatalog;
use App\Support\SpecLabels;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/** Products of the account's own brands. Writing goes through BrandCatalog, which checks the brand again. */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'products';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = false;

    public static function getModelLabel(): string
    {
        return __('Product');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Products');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('brand_id', auth()->user()?->brandIds() ?? []);
    }

    public static function canViewAny(): bool
    {
        return (auth()->user()?->brandIds() ?? []) !== [];
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return in_array((int) $record->brand_id, auth()->user()?->brandIds() ?? [], true);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** @return array<string, array{0:string, 1:string}> status => [label, badge colour] */
    public static function statuses(): array
    {
        return [
            Product::STATUS_PUBLISHED => [__('Published'), 'success'],
            Product::STATUS_SUBMITTED => [__('Waiting for approval'), 'warning'],
            Product::STATUS_DRAFT => [__('Draft'), 'gray'],
            Product::STATUS_REVIEW => [__('Found automatically, not public'), 'info'],
            Product::STATUS_WITHDRAWN => [__('Taken offline'), 'danger'],
        ];
    }

    public static function form(Schema $schema): Schema
    {
        $de = app()->getLocale() === 'de';

        return $schema->columns(1)->components([
            Section::make(__('Product'))->columns(2)->schema([
                Select::make('brand_id')->label(__('Brand'))->required()->visibleOn('create')->columnSpanFull()
                    ->options(fn () => Brand::whereIn('id', auth()->user()->brandIds())->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn () => auth()->user()->brandIds()[0] ?? null)
                    ->hidden(fn (string $operation) => $operation !== 'create' || count(auth()->user()->brandIds()) < 2),
                TextInput::make('name')->label(__('Product name'))->required()->maxLength(191)
                    ->helperText(__('Without the brand name.')),
                Select::make('category_id')->label(__('Category'))->required()
                    ->options(fn () => Category::orderBy('sort')->pluck($de ? 'name_de' : 'name_en', 'id')->all()),
                Textarea::make('summary')->label(__('Description'))->rows(5)->maxLength(3000)->columnSpanFull()
                    ->helperText(__('German is best: most visitors read the German site.')),
                TextInput::make('source_url')->label(__('Product page on your website'))->url()->rule('url:http,https')->maxLength(1000)->placeholder('https://')->columnSpanFull(),
            ]),
            Section::make(__('Photo'))->columns(2)->schema([
                Placeholder::make('current')->label(__('Current photo'))->visibleOn('edit')
                    ->content(fn (?Product $record) => $record ? new HtmlString('<img src="'.e($record->imageUrl()).'" alt="" style="max-height:180px;max-width:100%;width:auto;object-fit:contain">') : null),
                FileUpload::make('new_image')->label(__('Upload a new photo'))->disk('public')->directory('brand-uploads')->visibility('public')
                    ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192)
                    ->helperText(__('JPG, PNG or WebP, up to 8 MB. A light background works best.')),
            ]),
            Section::make(__('Price'))->columns(3)->schema([
                TextInput::make('price')->label(__('Price'))->numeric()->minValue(0.01)->maxValue(999999)->step('0.01')
                    ->helperText(__('Empty: price on request.')),
                Select::make('currency')->label(__('Currency'))->options(array_combine(Product::CURRENCIES, Product::CURRENCIES))->default('EUR')->required()->selectablePlaceholder(false),
                Toggle::make('price_excl_vat')->label(__('Price without VAT'))->inline(false),
            ]),
            Section::make(__('Technical data'))->schema([
                Repeater::make('specs')->hiddenLabel()->defaultItems(0)->maxItems(80)->reorderable()->addActionLabel(__('Add a value'))
                    ->table([TableColumn::make(__('Property')), TableColumn::make(__('Value'))])
                    ->schema([
                        Hidden::make('key'),
                        TextInput::make('label')->label(__('Property'))->required()->maxLength(120)->datalist(SpecLabels::known()),
                        TextInput::make('value')->label(__('Value'))->required()->maxLength(500),
                    ]),
            ]),
            Section::make(__('Replacement filters'))->description(__('Prices and lifetimes feed the 5-year cost calculation.'))->schema([
                Repeater::make('filters')->hiddenLabel()->defaultItems(0)->maxItems(30)->reorderable(false)->addActionLabel(__('Add a filter'))
                    ->table([TableColumn::make(__('Name')), TableColumn::make(__('Model number')), TableColumn::make(__('Lifetime (months)')), TableColumn::make(__('Price')), TableColumn::make(__('Link'))])
                    ->schema([
                        TextInput::make('name')->label(__('Name'))->required()->maxLength(191),
                        TextInput::make('model_number')->label(__('Model number'))->maxLength(120),
                        TextInput::make('lifetime_months')->label(__('Lifetime (months)'))->numeric()->minValue(0.1)->maxValue(240),
                        TextInput::make('price')->label(__('Price'))->numeric()->minValue(0)->maxValue(99999),
                        TextInput::make('source_url')->label(__('Link'))->url()->rule('url:http,https')->maxLength(1000),
                    ]),
            ]),
            Section::make(__('Certificates'))->description(__('Shown as a manufacturer claim. Please link the certificate or the database entry.'))->schema([
                Repeater::make('certificates')->hiddenLabel()->defaultItems(0)->maxItems(20)->reorderable(false)->addActionLabel(__('Add a certificate'))
                    ->table([TableColumn::make(__('Standard / certificate')), TableColumn::make(__('Issued by')), TableColumn::make(__('Link'))])
                    ->schema([
                        TextInput::make('name')->label(__('Standard / certificate'))->required()->maxLength(120)->placeholder('NSF/ANSI 58'),
                        TextInput::make('issuer')->label(__('Issued by'))->maxLength(120)->placeholder('NSF, TÜV …'),
                        TextInput::make('url')->label(__('Link'))->url()->rule('url:http,https')->maxLength(1000),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                ImageColumn::make('image')->label('')->getStateUsing(fn (Product $r) => $r->imageUrl())->square(),
                TextColumn::make('name')->label(__('Product'))->searchable()->sortable()->wrap()
                    ->description(fn (Product $r) => $r->review_note ? __('Please correct').': '.$r->review_note : null),
                TextColumn::make('brand_name')->label(__('Brand'))->visible(fn () => count(auth()->user()->brandIds()) > 1),
                TextColumn::make('price')->label(__('Price'))->sortable()->placeholder('–')
                    ->formatStateUsing(fn (Product $r) => $r->money($r->price, 2)),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state) => self::statuses()[$state][0] ?? $state)
                    ->color(fn (string $state) => self::statuses()[$state][1] ?? 'gray'),
                TextColumn::make('updated_at')->label(__('Changed'))->dateTime('d.m.Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(array_map(fn ($s) => $s[0], self::statuses())),
            ])
            ->recordActions([self::viewAction(), EditAction::make(), self::submitAction()]);
    }

    public static function viewAction(): Action
    {
        return Action::make('view')->label(fn (Product $record) => $record->status === Product::STATUS_PUBLISHED ? __('View') : __('Preview'))
            ->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->url(fn (Product $record) => $record->url())->openUrlInNewTab();
    }

    public static function submitAction(): Action
    {
        return Action::make('submit')->label(__('Submit for approval'))->icon('heroicon-o-paper-airplane')->color('success')
            ->visible(fn (Product $record) => in_array($record->status, [Product::STATUS_DRAFT, Product::STATUS_REVIEW], true))
            ->requiresConfirmation()->modalDescription(__('We check new products before they appear on the website.'))
            ->action(function (Product $record) {
                app(BrandCatalog::class)->submit($record, auth()->user());
                Notification::make()->title(__('Submitted. We will check the product.'))->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
