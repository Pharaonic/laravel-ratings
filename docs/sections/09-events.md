## Events

The package dispatches three events, only when a call actually changed the table:

| Event | Dispatched by | Not dispatched |
| --- | --- | --- |
| `Pharaonic\Laravel\Ratings\Events\RatingCreated` | `rate()`, `rateBy()` when they insert the rating | When the rating already existed |
| `Pharaonic\Laravel\Ratings\Events\RatingUpdated` | `rate()`, `rateBy()` when they change the value or the comment | When nothing changed; for a direct `$rating->save()` or `update()` |
| `Pharaonic\Laravel\Ratings\Events\RatingRemoved` | `unrate()`, `unrateBy()` when they delete the rating | When there was none, and for the cleanup on delete |

Each has the public properties `$rating`, `$rater`, and `$rateable`. `RatingUpdated` also has `$previousValue` and `$previousComment`, what the rating held before the call, so a listener can adjust a stored total without reading the table again. In `RatingRemoved`, `$rating` is the deleted row, with `exists` false.

```php title="app/Listeners/UpdateProductScore.php"
namespace App\Listeners;

use Pharaonic\Laravel\Ratings\Events\RatingUpdated;

class UpdateProductScore
{
    public function handle(RatingUpdated $event)
    {
        $event->rateable->increment('score_total', $event->rating->value - $event->previousValue);
    }
}
```

Laravel discovers the listener in `app/Listeners` from the `RatingUpdated` type of its `handle()` method. To register it yourself, add it in a service provider:

```php title="app/Providers/AppServiceProvider.php"
use App\Listeners\UpdateProductScore;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Ratings\Events\RatingUpdated;

public function boot(): void
{
    Event::listen(RatingUpdated::class, UpdateProductScore::class);
}
```

### When listeners run

An event is dispatched once the change is committed:

- outside a transaction of yours, right after the write's own transaction commits. When the database reports a deadlock or a conflict, the write is retried before any event, so a retried write dispatches once;
- inside one, when your outermost transaction on the rating model's connection commits. An inner transaction's commit is not enough;
- when your transaction rolls back, or a nested transaction of yours that the call ran in rolls back, the event is dropped and never dispatched.

So a listener always sees a rating that is stored.

### Testing with RefreshDatabase

`RefreshDatabase` wraps each test in a transaction that never commits. The package does not count it as yours: in a test, an event is dispatched right after the write, or when the test's own outermost transaction commits, as it would be in production. Assert it with `Event::fake()`:

```php
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Ratings\Events\RatingCreated;

class RateProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_rating_a_product_dispatches_the_event()
    {
        Event::fake([RatingCreated::class]);

        $user->rate($product, 5);

        Event::assertDispatched(RatingCreated::class);
    }
}
```

The package tells that transaction apart because `RefreshDatabase` begins it without Laravel's `TransactionBeginning` event. A transaction begun by other code with the connection's event dispatcher removed is left out the same way.

### Turning events off

Set `events` to `false` in `config/pharaonic/ratings.php` to stop dispatching the three events everywhere. To skip them for one piece of code, such as an import, wrap it in `Rating::withoutRatingEvents()`:

```php
use Pharaonic\Laravel\Ratings\Models\Rating;

$imported = Rating::withoutRatingEvents(function () use ($user, $products) {
    foreach ($products as $product) {
        $user->rate($product, 5);
    }

    return count($products);
});
```

It returns the callback's result. Scopes nest, events come back when the callback ends, even when it throws, and a rating written inside the scope stays silent when your transaction commits after the scope ended. It only affects these three events: Laravel's own events, other packages' events, and the `Rating` model's Eloquent events still fire.

### Model events

Inserts and updates go through Eloquent's `save()`, so the `Rating` model's own `saving`, `creating`, `created`, `updating`, `updated`, and `saved` events fire. A call that changes nothing fires none of them.

- A listener that returns `false` from `saving`, `creating`, or `updating` cancels the write. `rate()` then throws a `RuntimeException` ("A model event cancelled saving the rating…") instead of returning a result for a rating that isn't stored, and no package event is dispatched.
- Direct `update()` and `save()` calls fire these model events only, not the package events.

The removal deletes the row with a query, so the `Rating` model's `deleting` and `deleted` events do not fire. Listen to `RatingRemoved` instead.
