<?php

namespace App\Providers\Filament;

use App\Filament\Brand\Pages\ConfirmEmail;
use App\Filament\Brand\Pages\Dashboard;
use App\Filament\Brand\Pages\Profile;
use App\Filament\Brand\Pages\Register;
use App\Filament\Brand\Support\InitialsAvatar;
use App\Http\Middleware\PortalLocale;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** /brand-portal: brand representatives manage their products, reviews and profile. */
class BrandPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('brand')
            ->path('brand-portal')
            ->brandName(fn () => 'WASSER.MARKET '.__('for brands'))
            ->favicon('/assets/favicon/favicon.svg')
            ->colors(['primary' => Color::Blue])
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->login()
            ->registration(Register::class)
            ->passwordReset()
            ->emailVerification(ConfirmEmail::class)
            ->profile(Profile::class)
            ->discoverResources(in: app_path('Filament/Brand/Resources'), for: 'App\Filament\Brand\Resources')
            ->discoverPages(in: app_path('Filament/Brand/Pages'), for: 'App\Filament\Brand\Pages')
            ->navigationItems([
                NavigationItem::make('site')->label(fn () => __('Open the website'))->icon('heroicon-o-arrow-top-right-on-square')
                    ->url('/', shouldOpenInNewTab: true)->sort(100),
            ])
            ->userMenuItems([
                Action::make('lang')->label(fn () => app()->getLocale() === 'de' ? 'English' : 'Deutsch')->icon('heroicon-o-language')
                    ->url(fn () => Dashboard::getUrl(panel: 'brand').'?lang='.(app()->getLocale() === 'de' ? 'en' : 'de')),
            ])
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn () => view('filament.brand.language'))
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->middleware([PortalLocale::class], isPersistent: true)
            ->authMiddleware([Authenticate::class]);
    }
}
