<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings\Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Ratings\Events\RatingCreated;
use Pharaonic\Laravel\Ratings\Events\RatingRemoved;
use Pharaonic\Laravel\Ratings\Events\RatingUpdated;
use Pharaonic\Laravel\Ratings\Models\Rating;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\Product;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\Schema;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\User;
use Pharaonic\Laravel\Ratings\Tests\TestCase;
use RuntimeException;

/**
 * An application's test that uses RefreshDatabase: the transaction it wraps
 * the test in never commits, so it is not the outermost transaction.
 */
class RefreshDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private ?string $file = null;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        // RefreshDatabase wraps an in-memory SQLite database in no transaction on every line.
        if ($app['config']->get('database.connections.testing.driver') === 'sqlite') {
            $this->file = (string) tempnam(sys_get_temp_dir(), 'laravel-ratings-');
            $app['config']->set('database.connections.testing.database', $this->file);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->beforeApplicationDestroyed(function () {
            if ($this->file !== null) {
                DB::disconnect('testing');
                @unlink($this->file);
            }
        });
    }

    /**
     * RefreshDatabase migrates the database itself.
     */
    protected function freshDatabase(): void
    {
    }

    /**
     * Migrate and create the fixture tables, then let RefreshDatabase open its transaction.
     */
    protected function refreshTestDatabase()
    {
        $this->app->make(Kernel::class)->call('migrate:fresh');
        Schema::create();
        $this->app->make(Kernel::class)->setArtisan(null);

        $this->beginDatabaseTransaction();
    }

    public function test_the_test_runs_inside_the_transaction_refresh_database_opened(): void
    {
        $this->assertSame(1, DB::transactionLevel());
    }

    public function test_events_are_dispatched_at_once_outside_the_tests_own_transactions(): void
    {
        Event::fake([RatingCreated::class, RatingUpdated::class, RatingRemoved::class]);
        $user = User::create();
        $product = Product::create();

        $user->rate($product, 4);
        Event::assertDispatchedTimes(RatingCreated::class, 1);

        $user->rate($product, 5);
        Event::assertDispatchedTimes(RatingUpdated::class, 1);

        $user->unrate($product);
        Event::assertDispatchedTimes(RatingRemoved::class, 1);
    }

    public function test_events_wait_for_the_tests_own_outermost_commit(): void
    {
        Event::fake([RatingCreated::class]);
        $user = User::create();

        DB::transaction(function () use ($user) {
            DB::transaction(function () use ($user) {
                $user->rate(Product::create(), 4);
            });

            Event::assertNotDispatched(RatingCreated::class);
        });

        Event::assertDispatchedTimes(RatingCreated::class, 1);
        $this->assertSame(1, DB::transactionLevel());
    }

    public function test_events_are_dropped_when_the_tests_own_transaction_rolls_back(): void
    {
        Event::fake([RatingCreated::class]);
        $user = User::create();
        $product = Product::create();

        try {
            DB::transaction(function () use ($user, $product) {
                $user->rate($product, 4);

                throw new RuntimeException('Rolled back.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Rolled back.', $exception->getMessage());
        }

        Event::assertNotDispatched(RatingCreated::class);
        $this->assertSame(0, Rating::query()->count());

        $user->rate($product, 3);
        Event::assertDispatchedTimes(RatingCreated::class, 1);
    }
}
