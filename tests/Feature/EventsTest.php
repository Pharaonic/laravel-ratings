<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Ratings\Events\RatingCreated;
use Pharaonic\Laravel\Ratings\Events\RatingRemoved;
use Pharaonic\Laravel\Ratings\Events\RatingUpdated;
use Pharaonic\Laravel\Ratings\Models\Rating;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\Product;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\User;

const RATING_EVENTS = [RatingCreated::class, RatingUpdated::class, RatingRemoved::class];

test('creating a rating dispatches rating created once', function () {
    Event::fake(RATING_EVENTS);
    $user = User::create();
    $product = Product::create();

    $rating = $user->rate($product, 4, 'Nice')->rating();

    Event::assertDispatchedTimes(RatingCreated::class, 1);
    Event::assertDispatched(RatingCreated::class, function (RatingCreated $event) use ($rating, $user, $product) {
        return $event->rating === $rating && $event->rater === $user && $event->rateable === $product;
    });
    Event::assertNotDispatched(RatingUpdated::class);
});

test('changing the value dispatches rating updated with the previous state', function () {
    $user = User::create();
    $product = Product::create();
    $user->rate($product, 4, 'Nice');
    Event::fake(RATING_EVENTS);

    $rating = $product->rateBy($user, 2)->rating();

    Event::assertDispatchedTimes(RatingUpdated::class, 1);
    Event::assertDispatched(RatingUpdated::class, function (RatingUpdated $event) use ($rating, $user, $product) {
        return $event->rating === $rating && $event->rater === $user && $event->rateable === $product
            && $event->previousValue === 4 && $event->previousComment === 'Nice'
            && $event->rating->value === 2 && $event->rating->comment === 'Nice';
    });
    Event::assertNotDispatched(RatingCreated::class);
});

test('changing only the comment dispatches rating updated', function () {
    $user = User::create();
    $product = Product::create();
    $user->rate($product, 4, 'Nice');
    Event::fake(RATING_EVENTS);

    $user->rate($product, 4, 'Nicer');
    $user->rate($product, 4, null);

    Event::assertDispatchedTimes(RatingUpdated::class, 2);
    Event::assertDispatched(RatingUpdated::class, function (RatingUpdated $event) {
        return $event->previousValue === 4 && $event->previousComment === 'Nicer' && $event->rating->comment === null;
    });
});

test('an unchanged rating dispatches nothing', function () {
    $user = User::create();
    $product = Product::create();
    $user->rate($product, 4, 'Nice');
    Event::fake(RATING_EVENTS);

    $user->rate($product, 4);
    $user->rate($product, 4, 'Nice');
    $user->rate($product, '4.0');

    Event::assertNotDispatched(RatingCreated::class);
    Event::assertNotDispatched(RatingUpdated::class);
});

test('removing a rating dispatches rating removed once', function () {
    $user = User::create();
    $product = Product::create();
    $user->rate($product, 3, 'Meh');
    Event::fake(RATING_EVENTS);

    $this->assertTrue($user->unrate($product));
    $this->assertFalse($user->unrate($product));
    $this->assertFalse($product->unrateBy($user));

    Event::assertDispatchedTimes(RatingRemoved::class, 1);
    Event::assertDispatched(RatingRemoved::class, function (RatingRemoved $event) use ($user, $product) {
        return $event->rater === $user && $event->rateable === $product
            && $event->rating->value === 3 && $event->rating->comment === 'Meh' && ! $event->rating->exists;
    });
});

test('a refused write dispatches nothing', function () {
    Event::fake(RATING_EVENTS);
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
});

test('a cancelled create is thrown not reported', function () {
    Event::fake(RATING_EVENTS);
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
});

test('a cancelled update is thrown not reported', function () {
    $user = User::create();
    $product = Product::create();
    $user->rate($product, 4, 'Nice');
    Event::fake(RATING_EVENTS);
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
});

test('the model events of the rating run for package writes', function () {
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
});

test('direct model writes dispatch model events only', function () {
    $user = User::create();
    $product = Product::create();
    $rating = $user->rate($product, 4)->rating();
    Event::fake(RATING_EVENTS);
    $updated = 0;
    Event::listen('eloquent.updated: '.Rating::class, function () use (&$updated) {
        $updated++;
    });

    $rating->update(['value' => 5, 'comment' => 'Direct']);

    $this->assertSame(1, $updated);
    Event::assertNotDispatched(RatingUpdated::class);
});

test('events come after the write and after the callers commit', function () {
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
});

test('events wait for the outermost commit', function () {
    Event::fake(RATING_EVENTS);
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
});

test('events for a write the caller rolls back are dropped', function () {
    Event::fake(RATING_EVENTS);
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
});

test('an inner commit followed by an outer rollback dispatches nothing', function () {
    Event::fake(RATING_EVENTS);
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
});

test('an inner rollback drops only its own events', function () {
    Event::fake(RATING_EVENTS);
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
});

test('events can be turned off', function () {
    Event::fake(RATING_EVENTS);
    $this->app['config']->set('pharaonic.ratings.events', false);
    $user = User::create();
    $product = Product::create();

    $this->assertTrue($user->rate($product, 4)->created());
    $this->assertTrue($user->rate($product, 5)->updated());
    $this->assertTrue($user->unrate($product));

    Event::assertNotDispatched(RatingCreated::class);
    Event::assertNotDispatched(RatingUpdated::class);
    Event::assertNotDispatched(RatingRemoved::class);
});

test('without rating events suppresses nested scopes and returns the result', function () {
    Event::fake(RATING_EVENTS);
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
});

test('without rating events restores the state when the callback throws', function () {
    Event::fake(RATING_EVENTS);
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
});

test('a change made inside the scope stays silent when its transaction commits later', function () {
    Event::fake(RATING_EVENTS);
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
});

test('suppression does not affect other events', function () {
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
});

test('consecutive operations do not share event state', function () {
    Event::fake(RATING_EVENTS);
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
});
