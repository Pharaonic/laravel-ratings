<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Pharaonic\Laravel\Ratings\Events\RatingCreated;
use Pharaonic\Laravel\Ratings\Events\RatingRemoved;
use Pharaonic\Laravel\Ratings\Events\RatingUpdated;
use Pharaonic\Laravel\Ratings\Models\Rating;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\Product;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\User;
use Pharaonic\Laravel\Ratings\Tests\TestCase;
use RuntimeException;

class EventsTest extends TestCase
{
    private const EVENTS = [RatingCreated::class, RatingUpdated::class, RatingRemoved::class];

    public function test_creating_a_rating_dispatches_rating_created_once(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $product = Product::create();

        $rating = $user->rate($product, 4, 'Nice')->rating();

        Event::assertDispatchedTimes(RatingCreated::class, 1);
        Event::assertDispatched(RatingCreated::class, function (RatingCreated $event) use ($rating, $user, $product) {
            return $event->rating === $rating && $event->rater === $user && $event->rateable === $product;
        });
        Event::assertNotDispatched(RatingUpdated::class);
    }

    public function test_changing_the_value_dispatches_rating_updated_with_the_previous_state(): void
    {
        $user = User::create();
        $product = Product::create();
        $user->rate($product, 4, 'Nice');
        Event::fake(self::EVENTS);

        $rating = $product->rateBy($user, 2)->rating();

        Event::assertDispatchedTimes(RatingUpdated::class, 1);
        Event::assertDispatched(RatingUpdated::class, function (RatingUpdated $event) use ($rating, $user, $product) {
            return $event->rating === $rating && $event->rater === $user && $event->rateable === $product
                && $event->previousValue === 4 && $event->previousComment === 'Nice'
                && $event->rating->value === 2 && $event->rating->comment === 'Nice';
        });
        Event::assertNotDispatched(RatingCreated::class);
    }

    public function test_changing_only_the_comment_dispatches_rating_updated(): void
    {
        $user = User::create();
        $product = Product::create();
        $user->rate($product, 4, 'Nice');
        Event::fake(self::EVENTS);

        $user->rate($product, 4, 'Nicer');
        $user->rate($product, 4, null);

        Event::assertDispatchedTimes(RatingUpdated::class, 2);
        Event::assertDispatched(RatingUpdated::class, function (RatingUpdated $event) {
            return $event->previousValue === 4 && $event->previousComment === 'Nicer' && $event->rating->comment === null;
        });
    }

    public function test_an_unchanged_rating_dispatches_nothing(): void
    {
        $user = User::create();
        $product = Product::create();
        $user->rate($product, 4, 'Nice');
        Event::fake(self::EVENTS);

        $user->rate($product, 4);
        $user->rate($product, 4, 'Nice');
        $user->rate($product, '4.0');

        Event::assertNotDispatched(RatingCreated::class);
        Event::assertNotDispatched(RatingUpdated::class);
    }

    public function test_removing_a_rating_dispatches_rating_removed_once(): void
    {
        $user = User::create();
        $product = Product::create();
        $user->rate($product, 3, 'Meh');
        Event::fake(self::EVENTS);

        $this->assertTrue($user->unrate($product));
        $this->assertFalse($user->unrate($product));
        $this->assertFalse($product->unrateBy($user));

        Event::assertDispatchedTimes(RatingRemoved::class, 1);
        Event::assertDispatched(RatingRemoved::class, function (RatingRemoved $event) use ($user, $product) {
            return $event->rater === $user && $event->rateable === $product
                && $event->rating->value === 3 && $event->rating->comment === 'Meh' && ! $event->rating->exists;
        });
    }

    public function test_a_refused_write_dispatches_nothing(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $product = Product::create();

        foreach ([function () use ($user, $product) {
            $user->rate($product, 9);
        }, function () use ($user, $product) {
            $user->rate($product, 4, 42);
        }] as $write) {
            try {
                $write();
                $this->fail('The write was accepted.');
            } catch (InvalidArgumentException $exception) {
            }
        }

        Event::assertNotDispatched(RatingCreated::class);
        $this->assertSame(0, Rating::query()->count());
    }

    public function test_a_cancelled_create_is_thrown_not_reported(): void
    {
        Event::fake(self::EVENTS);
        Event::listen('eloquent.creating: '.Rating::class, function () {
            return false;
        });

        try {
            User::create()->rate(Product::create(), 4);
            $this->fail('A cancelled create was reported.');
        } catch (RuntimeException $exception) {
            $this->assertSame('A model event cancelled saving the rating, so it was not created.', $exception->getMessage());
        }

        Event::assertNotDispatched(RatingCreated::class);
        $this->assertSame(0, Rating::query()->count());
    }

    public function test_a_cancelled_update_is_thrown_not_reported(): void
    {
        $user = User::create();
        $product = Product::create();
        $user->rate($product, 4, 'Nice');
        Event::fake(self::EVENTS);
        Event::listen('eloquent.updating: '.Rating::class, function () {
            return false;
        });

        try {
            $user->rate($product, 5);
            $this->fail('A cancelled update was reported.');
        } catch (RuntimeException $exception) {
            $this->assertSame('A model event cancelled saving the rating, so it was not updated.', $exception->getMessage());
        }

        Event::assertNotDispatched(RatingUpdated::class);
        $this->assertSame(4, $user->ratingFor($product)?->value);
    }

    public function test_the_model_events_of_the_rating_run_for_package_writes(): void
    {
        $fired = [];

        foreach (['saving', 'creating', 'created', 'updating', 'updated', 'saved'] as $name) {
            Event::listen("eloquent.{$name}: ".Rating::class, function () use (&$fired, $name) {
                $fired[] = $name;
            });
        }

        $user = User::create();
        $product = Product::create();
        $user->rate($product, 4);
        $this->assertSame(['saving', 'creating', 'created', 'saved'], $fired);

        $fired = [];
        $user->rate($product, 5);
        $this->assertSame(['saving', 'updating', 'updated', 'saved'], $fired);

        $fired = [];
        $user->rate($product, 5);
        $this->assertSame([], $fired);
    }

    public function test_direct_model_writes_dispatch_model_events_only(): void
    {
        $user = User::create();
        $product = Product::create();
        $rating = $user->rate($product, 4)->rating();
        Event::fake(self::EVENTS);
        $updated = 0;
        Event::listen('eloquent.updated: '.Rating::class, function () use (&$updated) {
            $updated++;
        });

        $rating->update(['value' => 5, 'comment' => 'Direct']);

        $this->assertSame(1, $updated);
        Event::assertNotDispatched(RatingUpdated::class);
    }

    public function test_events_come_after_the_write_and_after_the_callers_commit(): void
    {
        $user = User::create();
        $product = Product::create();
        $seen = [];
        Event::listen(RatingCreated::class, function (RatingCreated $event) use (&$seen) {
            // The row is there when the listener runs.
            $seen[] = [DB::transactionLevel(), Rating::query()->whereKey($event->rating->getKey())->exists()];
        });

        $user->rate($product, 4);
        $this->assertSame([[0, true]], $seen);

        $seen = [];
        DB::transaction(function () use ($user, &$seen) {
            $user->rate(Product::create(), 4);
            $this->assertSame([], $seen);
        });

        // Inside a caller's transaction, the event waits for that transaction to commit.
        $this->assertSame([[0, true]], $seen);
    }

    public function test_events_wait_for_the_outermost_commit(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $product = Product::create();

        DB::transaction(function () use ($user, $product) {
            DB::transaction(function () use ($user, $product) {
                $user->rate($product, 4);
                $user->rate($product, 5);
            });

            // The inner commit is not enough.
            Event::assertNotDispatched(RatingCreated::class);
            Event::assertNotDispatched(RatingUpdated::class);

            $user->unrate($product);
        });

        Event::assertDispatchedTimes(RatingCreated::class, 1);
        Event::assertDispatchedTimes(RatingUpdated::class, 1);
        Event::assertDispatchedTimes(RatingRemoved::class, 1);
    }

    public function test_events_for_a_write_the_caller_rolls_back_are_dropped(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $product = Product::create();

        DB::beginTransaction();
        $user->rate($product, 4);
        DB::rollBack();

        Event::assertNotDispatched(RatingCreated::class);
        $this->assertSame(0, Rating::query()->count());

        // A later, unrelated commit does not bring them back.
        DB::transaction(function () {
            Product::create();
        });

        Event::assertNotDispatched(RatingCreated::class);
    }

    public function test_an_inner_commit_followed_by_an_outer_rollback_dispatches_nothing(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $product = Product::create();

        try {
            DB::transaction(function () use ($user, $product) {
                DB::transaction(function () use ($user, $product) {
                    $user->rate($product, 4);
                });

                throw new RuntimeException('Outer rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Outer rollback', $exception->getMessage());
        }

        Event::assertNotDispatched(RatingCreated::class);
        $this->assertSame(0, Rating::query()->count());
    }

    public function test_an_inner_rollback_drops_only_its_own_events(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $kept = Product::create();
        $dropped = Product::create();

        DB::transaction(function () use ($user, $kept, $dropped) {
            $user->rate($kept, 4);

            try {
                DB::transaction(function () use ($user, $dropped) {
                    $user->rate($dropped, 4);

                    throw new RuntimeException('Inner rollback');
                });
            } catch (RuntimeException $exception) {
                $this->assertSame('Inner rollback', $exception->getMessage());
            }
        });

        Event::assertDispatchedTimes(RatingCreated::class, 1);
        Event::assertDispatched(RatingCreated::class, function (RatingCreated $event) use ($kept) {
            return $event->rateable === $kept;
        });
    }

    public function test_events_can_be_turned_off(): void
    {
        Event::fake(self::EVENTS);
        $this->app['config']->set('pharaonic.ratings.events', false);
        $user = User::create();
        $product = Product::create();

        $this->assertTrue($user->rate($product, 4)->created());
        $this->assertTrue($user->rate($product, 5)->updated());
        $this->assertTrue($user->unrate($product));

        Event::assertNotDispatched(RatingCreated::class);
        Event::assertNotDispatched(RatingUpdated::class);
        Event::assertNotDispatched(RatingRemoved::class);
    }

    public function test_without_rating_events_suppresses_nested_scopes_and_returns_the_result(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $product = Product::create();

        $result = Rating::withoutRatingEvents(function () use ($user, $product) {
            $user->rate($product, 4);

            Rating::withoutRatingEvents(function () use ($user, $product) {
                $user->rate($product, 5);
            });

            // Still suppressed after the inner scope ended.
            $user->unrate($product);

            return 'done';
        });

        $this->assertSame('done', $result);
        Event::assertNotDispatched(RatingCreated::class);
        Event::assertNotDispatched(RatingUpdated::class);
        Event::assertNotDispatched(RatingRemoved::class);

        // Events come back after the scope.
        $user->rate($product, 3);
        Event::assertDispatchedTimes(RatingCreated::class, 1);
    }

    public function test_without_rating_events_restores_the_state_when_the_callback_throws(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $product = Product::create();

        try {
            Rating::withoutRatingEvents(function () {
                throw new RuntimeException('Failed');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Failed', $exception->getMessage());
        }

        $user->rate($product, 4);
        Event::assertDispatchedTimes(RatingCreated::class, 1);
    }

    public function test_a_change_made_inside_the_scope_stays_silent_when_its_transaction_commits_later(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();
        $silent = Product::create();
        $loud = Product::create();

        DB::transaction(function () use ($user, $silent, $loud) {
            Rating::withoutRatingEvents(function () use ($user, $silent) {
                $user->rate($silent, 4);
            });

            $user->rate($loud, 4);
        });

        Event::assertDispatchedTimes(RatingCreated::class, 1);
        Event::assertDispatched(RatingCreated::class, function (RatingCreated $event) use ($loud) {
            return $event->rateable === $loud;
        });
    }

    public function test_suppression_does_not_affect_other_events(): void
    {
        $user = User::create();
        $product = Product::create();
        $saved = 0;
        $other = 0;
        Rating::saved(function () use (&$saved) {
            $saved++;
        });
        Event::listen('audit.other', function () use (&$other) {
            $other++;
        });

        Rating::withoutRatingEvents(function () use ($user, $product) {
            $user->rate($product, 4);
            Event::dispatch('audit.other');
        });

        $this->assertSame(1, $saved);
        $this->assertSame(1, $other);
    }

    public function test_consecutive_operations_do_not_share_event_state(): void
    {
        Event::fake(self::EVENTS);
        $user = User::create();

        // A first operation that fails inside a suppressed scope and a rolled-back transaction.
        try {
            Rating::withoutRatingEvents(function () use ($user) {
                DB::transaction(function () use ($user) {
                    $user->rate(Product::create(), 4);

                    throw new RuntimeException('First operation failed');
                });
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('First operation failed', $exception->getMessage());
        }

        // The next operation, as the next job in the same worker, is unaffected.
        $this->assertSame(0, DB::transactionLevel());
        $user->rate(Product::create(), 4);

        Event::assertDispatchedTimes(RatingCreated::class, 1);
    }
}
