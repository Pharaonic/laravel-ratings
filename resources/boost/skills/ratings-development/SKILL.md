---
name: ratings-development
description: Add and query ratings with pharaonic/laravel-ratings, covering the CanRate and HasRatings traits, rate() results, comments, rating scales, aggregates and scopes, the Rating model, events, configuration, deletes and concurrency. Use when letting one model rate another, showing averages or star distributions, or testing code that rates.
---

# Laravel Ratings Development

## When to use this skill

Use this skill when a model rates another (users rate products, customers rate courses), when reading averages, counts, sums or distributions, when filtering models by rating, or when listening to or testing rating changes.

## Setup

- `composer require pharaonic/laravel-ratings`, then `php artisan migrate`: the provider is auto-discovered and its migration creates the `ratings` table.
- Optional: `php artisan vendor:publish --tag=ratings-config` creates `config/pharaonic/ratings.php`; `--tag=ratings-migrations` publishes the migration, `--tag=ratings-translations` the English and Arabic messages.
- Set `connection` and `table` before the first `migrate`: changing them later does not move or rename the table.

## Configuration (`pharaonic.ratings.*`)

| Key | Default | Meaning |
| --- | --- | --- |
| `connection` | `null` | Connection of the ratings table (`null` = default). A rating model's own `$connection` wins. |
| `model` | `Models\Rating::class` | The model the package reads, writes and returns: `Rating` or a subclass. |
| `table` | `ratings` | Table name. A rating model's own `$table` wins. |
| `events` | `true` | Dispatch `RatingCreated`, `RatingUpdated`, `RatingRemoved`. |
| `min`, `max`, `step` | `1`, `5`, `1` | Default scale. `step > 0`, `max > min`, `max - min` a whole number of steps, up to 4 decimals. |
| `cleanup_on_soft_delete` | `false` | Delete a model's ratings when it is soft deleted (a restore does not bring them back). |
| `cleanup_on_force_delete` | `true` | Delete them on a force delete, or the delete of a model without `SoftDeletes`. |

`cleanup_on_delete` is the deprecated name of `cleanup_on_force_delete`; `false` there still keeps the ratings.

## The traits

`Pharaonic\Laravel\Ratings\Concerns\CanRate`, on the model that gives ratings:

- `rate(Model $rateable, $value, $comment = null): RatingResult`: create or update this model's rating.
- `ratingFor(Model $rateable): ?Rating`, `hasRated(Model $rateable): bool`.
- `unrate(Model $rateable): bool`: `true` when this call deleted the rating.
- `givenRatings(): MorphMany`.

`Pharaonic\Laravel\Ratings\Concerns\HasRatings`, on the model that is rated:

- `rateBy(Model $rater, $value, $comment = null): RatingResult`, `ratingFrom(Model $rater): ?Rating`, `ratedBy(Model $rater): bool`, `unrateBy(Model $rater): bool`.
- `ratings(): MorphMany`, `ratingsWithComments(): MorphMany`.
- `ratingScale(): array` (`['min' => …, 'max' => …, 'step' => …]`): override it for a scale per model; it may use the model's attributes.
- `averageRating(): ?float` (rounded half up to 4 decimals), `ratingsCount(): int`, `ratingsSum(): int|float` (`0` without ratings), `ratingDistribution(): array` (only values that occur, ascending; whole values as int keys, others as decimal strings such as `'4.5'`).
- Scopes: `whereRatedBy(Model $rater)`, `whereRatingAtLeast($average)` (compares the average rounded like `averageRating()`; models without ratings never match).

Rating `ratings` works with `with()`, `withCount()`, `has()` and `whereHas()`.

```php
$result = $user->rate($product, 4.5);  // on a scale with half steps
$result->status();    // 'created', 'updated' or 'unchanged'
$result->changed();   // created() || updated()
$result->previous();  // value before the call, null when created
$result->current();   // value after the call
$result->rating();    // the Rating model
```

## Comments

Whether the comment argument was passed matters: omitted keeps the stored comment (a new rating has none), a string replaces it, `null` clears it. A blank string is stored as `null`. Comments are valid UTF-8 strings of up to 65,535 bytes.

```php
$user->rate($product, 5, 'Great');  // sets the comment
$user->rate($product, 4);           // keeps 'Great'
$user->rate($product, 4, null);     // clears it
```

## Values

Ints, finite floats or decimal strings, up to 4 decimal places and 6 whole digits. They come back as `int` when whole, `float` otherwise. The same value in another form (`4`, `4.0`, `'4.0000'`) is `unchanged()`: no write, no event.

## The Rating model

`Pharaonic\Laravel\Ratings\Models\Rating`: columns `rater_type`, `rater_id`, `rateable_type`, `rateable_id`, `value`, `comment`; relations `rater()`, `rateable()`; scopes `whereRater($model)`, `whereRateable($model)`; fillable `value`, `comment`. `save()` and `update()` check the value against the scale too. To customize it, extend it and set `pharaonic.ratings.model`.

## Events

`Pharaonic\Laravel\Ratings\Events\RatingCreated`, `RatingUpdated` (adds `$previousValue`, `$previousComment`) and `RatingRemoved`, each with `$rating`, `$rater`, `$rateable`. Dispatched only when `rate()`, `rateBy()`, `unrate()` or `unrateBy()` changed a row, after the outermost transaction commits; dropped on rollback. `Rating::withoutRatingEvents(fn () => ...)` silences them for one callback. Cleanup on delete and direct model saves dispatch none of them.

## Pitfalls

- Both models must exist: rating an unsaved model throws `InvalidArgumentException`.
- Ids are stored as strings of up to 64 characters, and morph types up to 191 (register a `Relation::morphMap()` alias for long class names). On MySQL and MariaDB the default collation compares string keys case-insensitively: `'abc'` and `'ABC'` share one rating unless the id columns get a binary collation.
- Query deletes (`Product::query()->delete()`), raw SQL and database cascades skip the cleanup and leave orphaned ratings.
- Inside your own transaction a deadlock or MariaDB error 1020 reaches you with the transaction rolled back: retry the whole transaction. Outside one, the package retries up to 5 runs.
- `whereHas()`, `withCount()` and the scopes need the ratings table and the rated models on one database.
- Errors: `InvalidArgumentException` (input), `UnexpectedValueException` (invalid scale or `model` setting, orphaned rateable), `RuntimeException` (a model event cancelled the save). Messages are translated (`ratings::messages`).

## Testing

- Use `RefreshDatabase` and `Event::fake([RatingCreated::class])`: the transaction `RefreshDatabase` opens does not count as yours, so events are dispatched right after the write.
- Assert with the trait methods (`$user->hasRated($product)`, `$product->averageRating()`) or `Rating::query()->whereRater($user)->count()`.
