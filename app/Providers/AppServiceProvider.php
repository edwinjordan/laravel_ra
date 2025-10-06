<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\Zitadel\Provider;
use App\Services\ZitadelProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Socialite::extend('zitadel', function ($app) {
            $config = $app['config']['services.zitadel'];
            return Socialite::buildProvider(ZitadelProvider::class, $config);
        });
    }
}
