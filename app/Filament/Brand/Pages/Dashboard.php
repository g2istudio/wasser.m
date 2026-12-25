<?php

namespace App\Filament\Brand\Pages;

use App\Models\BrandMember;
use App\Models\Product;
use App\Models\Review;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class Dashboard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = -10;

    protected static ?string $slug = '/';

    protected string $view = 'filament.brand.dashboard';

    public static function getNavigationLabel(): string
    {
        return __('Overview');
    }

    public function getTitle(): string
    {
        return __('Overview');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('requestBrand')->label(__('Request another brand'))->color('gray')
                ->schema(fn () => Register::brandFields(auth()->user()->email))
                ->action(function (array $data) {
                    $user = auth()->user();
                    $open = $user->brandMembers()->where('status', 'pending')->count();
                    $known = ! empty($data['brand_id']) && $user->brandMembers()->where('brand_id', $data['brand_id'])->where('status', '!=', 'rejected')->exists();
                    if ($open >= 5 || $known) {
                        Notification::make()->title(__('This request already exists or too many requests are open.'))->warning()->send();

                        return;
                    }
                    BrandMember::request($user, $data);
                    Notification::make()->title(__('Request sent. We will check it.'))->success()->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        $ids = auth()->user()->brandIds();
        $products = fn (string ...$status) => Product::whereIn('brand_id', $ids)->whereIn('status', $status)->count();

        return [
            'members' => auth()->user()->brandMembers()->with('brand')->latest('id')->get(),
            'active' => $ids !== [],
            // another person asks for a brand of this account; who it is stays with the admin
            'disputes' => BrandMember::submitted()->whereIn('brand_id', $ids)->where('user_id', '!=', auth()->id())->with('brand')->get()->pluck('brand.name')->unique()->implode(', '),
            'stats' => [
                [__('Published products'), $products(Product::STATUS_PUBLISHED), 'products'],
                [__('Waiting for approval'), $products(Product::STATUS_SUBMITTED), 'products'],
                [__('Drafts'), $products(Product::STATUS_DRAFT), 'products'],
                [__('Reviews without a reply'), Review::approved()->whereNull('brand_reply')->whereHas('product', fn ($q) => $q->whereIn('brand_id', $ids))->count(), 'reviews'],
            ],
        ];
    }
}
