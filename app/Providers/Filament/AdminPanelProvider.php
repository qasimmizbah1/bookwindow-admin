<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\VendorProfileResource;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            ->colors([
                'primary' => Color::Emerald,
            ])
             ->plugins([
            \Biostate\FilamentMenuBuilder\FilamentMenuBuilderPlugin::make(),
        ])
            ->font(family:'Poppins')
            ->navigationGroups([
                NavigationGroup::make('Shop'),
                NavigationGroup::make('Catalogue'),
                NavigationGroup::make('Reports'),
                NavigationGroup::make('Menu'),
                NavigationGroup::make('Shipping'),
                NavigationGroup::make('Payments'),
                NavigationGroup::make('Settings'),
                NavigationGroup::make('User Management'),
                // NavigationGroup::make('Locations'),
                NavigationGroup::make('Pages'),
                NavigationGroup::make('Blog'),
                NavigationGroup::make('News Management'),
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): HtmlString => new HtmlString('<meta name="robots" content="noindex, nofollow, noarchive, nosnippet">' . PHP_EOL)
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                function (): HtmlString {
                    $user = auth()->user();
                    if (! $user || $user->isVendor()) {
                        return new HtmlString('');
                    }

                    $actionUrl = e(route('admin.flush-cache'));
                    $csrf = e(csrf_token());

                    return new HtmlString(<<<HTML
                        <form method="POST" action="{$actionUrl}" class="inline-flex items-center mr-2">
                            <input type="hidden" name="_token" value="{$csrf}">
                            <button
                                type="submit"
                                title="Flush Backend &amp; Frontend Cache"
                                style="background-color:#ef4444;color:#ffffff;"
                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold shadow-sm transition hover:opacity-90 focus:outline-none"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                </svg>
                                <span>Flush Cache</span>
                            </button>
                        </form>
                    HTML);
                }
            )
            ->userMenuItems([
                MenuItem::make()
                    ->label('Store Profile')
                    ->url(fn (): string => VendorProfileResource::getUrl('index'))
                    ->icon('heroicon-o-building-storefront')
                    ->visible(fn (): bool => auth()->user()?->isVendor() ?? false),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                // Widgets\AccountWidget::class,
                // Widgets\FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
    
}
