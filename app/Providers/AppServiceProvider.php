<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Order;
use App\Observers\OrderObserver;


if (file_exists(app_path('helpers.php'))) {
    require_once app_path('helpers.php');
}

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Services\SalesAnalyticsService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
         Order::observe(OrderObserver::class);

        \Filament\Tables\Table::$defaultCurrency = config('app.currency', 'INR');
        \Filament\Tables\Table::$defaultNumberLocale = config('app.currency_locale', 'en_IN');
        \Illuminate\Support\Number::useCurrency(config('app.currency', 'INR'));

        // Gate Policies for Menu Builder
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Menu::class, \App\Policies\MenuPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\MenuItem::class, \App\Policies\MenuItemPolicy::class);
        if (class_exists(\Biostate\FilamentMenuBuilder\Models\Menu::class)) {
            \Illuminate\Support\Facades\Gate::policy(\Biostate\FilamentMenuBuilder\Models\Menu::class, \App\Policies\MenuPolicy::class);
        }
        if (class_exists(\Biostate\FilamentMenuBuilder\Models\MenuItem::class)) {
            \Illuminate\Support\Facades\Gate::policy(\Biostate\FilamentMenuBuilder\Models\MenuItem::class, \App\Policies\MenuItemPolicy::class);
            \Biostate\FilamentMenuBuilder\Models\MenuItem::saved(fn () => \Illuminate\Support\Facades\Cache::forget('api_menu_items'));
            \Biostate\FilamentMenuBuilder\Models\MenuItem::deleted(fn () => \Illuminate\Support\Facades\Cache::forget('api_menu_items'));
        }
        if (class_exists(\Biostate\FilamentMenuBuilder\Models\Menu::class)) {
            \Biostate\FilamentMenuBuilder\Models\Menu::saved(fn () => \Illuminate\Support\Facades\Cache::forget('api_menu_items'));
            \Biostate\FilamentMenuBuilder\Models\Menu::deleted(fn () => \Illuminate\Support\Facades\Cache::forget('api_menu_items'));
        }
        \App\Models\Menu::saved(fn () => \Illuminate\Support\Facades\Cache::forget('api_menu_items'));
        \App\Models\Menu::deleted(fn () => \Illuminate\Support\Facades\Cache::forget('api_menu_items'));
        \App\Models\MenuItem::saved(fn () => \Illuminate\Support\Facades\Cache::forget('api_menu_items'));
        \App\Models\MenuItem::deleted(fn () => \Illuminate\Support\Facades\Cache::forget('api_menu_items'));
        
    }
}
