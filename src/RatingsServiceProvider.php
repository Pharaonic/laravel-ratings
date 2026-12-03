<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings;

use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Ratings\Support\Transactions;

final class RatingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ratings.php', 'pharaonic.ratings');

        $this->app->singleton(Transactions::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'ratings');

        // Laravel's own after-commit dispatch starts at 8.19 (ShouldDispatchAfterCommit
        // at 10.30), so the package follows the transactions itself.
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event): void {
            $this->transactions()->began($event);
        });
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event): void {
            $this->transactions()->committed($event);
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
            $this->transactions()->rolledBack($event);
        });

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

    private function transactions(): Transactions
    {
        $transactions = $this->app->make(Transactions::class);
        assert($transactions instanceof Transactions);

        return $transactions;
    }
}
