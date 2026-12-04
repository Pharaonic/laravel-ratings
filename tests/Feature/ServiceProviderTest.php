<?php

declare(strict_types=1);

use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Ratings\Models\Rating;
use Pharaonic\Laravel\Ratings\RatingsServiceProvider;

test('the provider is registered', function () {
    $this->assertNotEmpty($this->app->getProviders(RatingsServiceProvider::class));
});

test('the configuration defaults are merged', function () {
    $this->assertNull($this->app['config']->get('pharaonic.ratings.connection'));
    $this->assertSame('ratings', $this->app['config']->get('pharaonic.ratings.table'));
    $this->assertSame(Rating::class, $this->app['config']->get('pharaonic.ratings.model'));
    $this->assertSame(1, $this->app['config']->get('pharaonic.ratings.min'));
    $this->assertSame(5, $this->app['config']->get('pharaonic.ratings.max'));
    $this->assertSame(1, $this->app['config']->get('pharaonic.ratings.step'));
    $this->assertFalse($this->app['config']->get('pharaonic.ratings.cleanup_on_soft_delete'));
    $this->assertTrue($this->app['config']->get('pharaonic.ratings.cleanup_on_force_delete'));
    $this->assertFalse($this->app['config']->has('pharaonic.ratings.cleanup_on_delete'));
    $this->assertTrue($this->app['config']->get('pharaonic.ratings.events'));
});

test('the configuration is published to config pharaonic', function () {
    $source = ratingsPublishPath(__DIR__.'/../../config/ratings.php');

    foreach (['pharaonic', 'laravel-ratings', 'pharaonic-config', 'ratings-config'] as $tag) {
        $published = ratingsPublishedPaths($tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(ratingsPublishPath($this->app->configPath('pharaonic/ratings.php')), $published[$source]);
    }
});

test('the migrations are published to database migrations', function () {
    $source = ratingsPublishPath(__DIR__.'/../../database/migrations');

    foreach (['pharaonic', 'laravel-ratings', 'pharaonic-migrations', 'ratings-migrations'] as $tag) {
        $published = ratingsPublishedPaths($tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(ratingsPublishPath($this->app->databasePath('migrations')), $published[$source]);
    }
});

test('the translations are published to the vendor ratings lang folder', function () {
    $source = ratingsPublishPath(__DIR__.'/../../resources/lang');

    foreach (['pharaonic', 'laravel-ratings', 'pharaonic-translations', 'ratings-translations'] as $tag) {
        $published = ratingsPublishedPaths($tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(ratingsPublishPath($this->app->resourcePath('lang/vendor/ratings')), $published[$source]);
    }
});

/**
 * The paths the provider publishes under the tag, source => target, compared
 * with forward slashes so they match on Windows too.
 *
 * @return array<string, string>
 */
function ratingsPublishedPaths(string $tag): array
{
    $published = [];

    foreach (ServiceProvider::pathsToPublish(RatingsServiceProvider::class, $tag) as $from => $to) {
        $published[ratingsPublishPath($from)] = ratingsPublishPath($to);
    }

    return $published;
}

/**
 * The real path when it exists, with forward slashes.
 */
function ratingsPublishPath(string $path): string
{
    return str_replace('\\', '/', realpath($path) ?: $path);
}
