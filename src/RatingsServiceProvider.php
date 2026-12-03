<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings;

use Illuminate\Support\ServiceProvider;

final class RatingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ratings.php', 'pharaonic.ratings');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'ratings');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/ratings.php' => $this->app->configPath('pharaonic/ratings.php'),
            ], ['pharaonic', 'laravel-ratings', 'pharaonic-config', 'ratings-config']);

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], ['pharaonic', 'laravel-ratings', 'pharaonic-migrations', 'ratings-migrations']);

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->resourcePath('lang/vendor/ratings'),
            ], ['pharaonic', 'laravel-ratings', 'pharaonic-translations', 'ratings-translations']);
        }
    }
}
