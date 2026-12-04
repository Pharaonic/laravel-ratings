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

test('the test runs inside the transaction refresh database opened', function () {
    $this->assertSame(1, DB::transactionLevel());
});

test('events are dispatched at once outside the tests own transactions', function () {
    Event::fake([RatingCreated::class, RatingUpdated::class, RatingRemoved::class]);
    $user = User::create();
    $product = Product::create();

    $user->rate($product, 4);
    Event::assertDispatchedTimes(RatingCreated::class, 1);

    $user->rate($product, 5);
    Event::assertDispatchedTimes(RatingUpdated::class, 1);

    $user->unrate($product);
    Event::assertDispatchedTimes(RatingRemoved::class, 1);
});

test('events wait for the tests own outermost commit', function () {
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
});

test('events are dropped when the tests own transaction rolls back', function () {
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
});
