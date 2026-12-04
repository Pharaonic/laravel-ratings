# Changelog

All notable changes to this project are documented here.

## 13.2.0 - Unreleased

### Added

- Supports PHP 8.6.
- The `connection` option (default `null`, the application's default connection): the migration creates the ratings table there, and every read, write, relation, aggregate, and cleanup uses it. A rating model that sets its own `$connection` keeps it.
- The `cleanup_on_soft_delete` (default `false`) and `cleanup_on_force_delete` (default `true`) options: delete a model's ratings on a soft delete, or keep them on a permanent delete (a force delete, or the delete of a model without `SoftDeletes`).
- Laravel Boost resources: a guideline (`resources/boost/guidelines/core.blade.php`) and a `ratings-development` skill, installed with `php artisan boost:install`, and an AI Ready docs section. Boost 2 installs both.
- Documentation of the `model` option, of how ids are stored, and of MySQL and MariaDB comparing string keys that differ only by case as one key, with a test on each database.

### Changed

- Outside a caller's transaction, a write that hits a deadlock, a lock wait timeout, a locked SQLite database, or a MariaDB snapshot conflict (error 1020) runs again after a short jittered pause, up to 5 runs in all, one budget for every such error and for a rating deleted under the write. Before, Laravel retried deadlocks up to 3 times within each of up to 3 runs. The errors are recognized from `errorInfo`, never from the message. Inside a caller's transaction nothing changes.
- In an application's tests, the transaction `RefreshDatabase` wraps a test in no longer counts as the outermost transaction: the events are dispatched at once outside the test's own transactions, and when its outermost transaction commits, so `Event::fake()` sees them.
- `RatingResult` moved to `Pharaonic\Laravel\Ratings\ValueObjects\RatingResult`; the internal `RatingManager` moved to `Services\`, and `RatingScale` to `ValueObjects\`.
- The configuration file lists `connection`, `model`, `table`, `events`, the scale, then the cleanup options.

### Deprecated

- `cleanup_on_delete`: use `cleanup_on_force_delete`. Set to `false`, it still keeps the ratings on a permanent delete.
- `Pharaonic\Laravel\Ratings\Support\RatingResult`: an alias of `Pharaonic\Laravel\Ratings\ValueObjects\RatingResult`, so type declarations and `instanceof` checks that use it keep working.
- Both stay for the whole 13.x line; they can only be removed in a future line.

### Compatibility

- No public method, event, translation key, or migration changed, and published configuration files keep working. Behavior changes: the retry budget outside a caller's transaction, and the event timing under `RefreshDatabase`, as described under Changed.

## 13.1.0 - 2026-12-04

### Added

- The `events` option (default `true`) and `Rating::withoutRatingEvents(callable)`, which silences `RatingCreated`, `RatingUpdated`, and `RatingRemoved` while the callback runs. A change made inside stays silent when its transaction commits later; scopes nest and end even when the callback throws.
- English and Arabic translations of every package message, in the `ratings` namespace, published with the `pharaonic`, `laravel-ratings`, `pharaonic-translations`, and `ratings-translations` tags.
- An upgrade guide.

### Changed

- Inside a database transaction, the package events are dispatched when the outermost transaction commits, and dropped when it rolls back. Before, they were dispatched before the caller's transaction committed, even when it then rolled back. Outside a transaction nothing changes.
- Inside a caller's transaction, a write joins it without a savepoint of its own, so a deadlock or a MariaDB snapshot conflict reaches the caller's transaction handling as the original `QueryException` (from Laravel 12.29, which treats error 1020 like a deadlock, wrapped in Laravel's `DeadlockException` when it happens in a nested transaction).
- Exception messages come from the translations and follow the application's locale. The English text is unchanged.
- Every PHP file declares strict types; the migration's `up()` and `down()` declare `void`.
- The package requires `illuminate/events` and `illuminate/translation`, which it uses through the `Event` and `Lang` facades.
- CI runs in stages behind a final `quality` gate, including MySQL 8.4, MariaDB 10.6 and 11.8, and PostgreSQL 16, with third-party actions pinned to commits.

### Fixed

- On MariaDB 11.6 and later (`innodb_snapshot_isolation` on), concurrent `rate()` calls on one pair failed with error 1020 ("Record has changed since last read"). The write now locks an existing rating as its transaction's first read, and retries a snapshot conflict outside a caller's transaction like a deadlock.
- Database errors are told apart from the SQLSTATE, the driver's error code, and the driver's own text, never from Laravel's exception message, which quotes the statement's bindings. Before, a stored morph type, key, or comment containing `UNIQUE constraint failed`, the pair index's name, or MariaDB's conflict text could make another error look like a lost insert or a conflict to retry. Index names are matched only where each database places them.

### Compatibility

- Behavior changes from 13.0.x: the event timing inside a caller's transaction, and the write joining that transaction without a savepoint, as described under Changed. No public method, config key, or migration changed.

## 13.0.0 - 2026-11-13

First release of the Laravel 13 line, built from 12.0.0.

### Compatibility

- Laravel 13 on PHP 8.3, 8.4 or 8.5. PHP 8.2 is no longer supported on this line.
- The same API and behavior as 12.0.0.

## 12.0.0 - 2026-11-13

First release of the Laravel 12 line, built from 11.0.0.

### Compatibility

- Laravel 12 on PHP 8.2, 8.3, 8.4 or 8.5.
- The same API and behavior as 11.0.0.

## 11.0.0 - 2026-11-13

First release of the Laravel 11 line, built from 10.0.0.

### Compatibility

- Laravel 11 on PHP 8.2, 8.3 or 8.4. PHP 8.1 is no longer supported on this line.
- The same API and behavior as 10.0.0.

## 10.0.0 - 2026-11-13

First release of the Laravel 10 line, built from 9.0.0.

### Compatibility

- Laravel 10 on PHP 8.1, 8.2 or 8.3. PHP 8.0 is no longer supported on this line.
- The same API and behavior as 9.0.0.

## 9.0.0 - 2026-11-13

First release of the Laravel 9 line, built from 8.0.0.

### Compatibility

- Laravel 9.33+ on PHP 8.0, 8.1 or 8.2. Laravel 9.33 is the first 9.x release that requires a Carbon release (2.62.1+) working on PHP 8.2; with older ones, every date method throws a `TypeError` on PHP 8.2.
- The same API and behavior as 8.0.0.

## 8.0.0 - 2026-11-13

First release of the Laravel 8 line, built from 7.0.0.

### Compatibility

- Laravel 8.75+ on PHP 8.0 and 8.1.
- The same API and behavior as 7.0.0.

## 7.0.0 - 2026-11-13

First release of the Laravel 7 line, built from 6.0.0.

### Compatibility

- Laravel 7.30+ on PHP 8.0.
- The same API and behavior as 6.0.0.

## 6.0.0 - 2026-11-13

### Added

- Initial release: polymorphic ratings between any two Eloquent models, with `CanRate` for the model that rates and `HasRatings` for the model that is rated.
- One rating per rater and rateable pair, enforced by a unique index. `rate()` and `rateBy()` create or update it and return a `RatingResult`: `created`, `updated`, or `unchanged`, with the previous and current value.
- An optional comment on each rating. Without a comment argument, `rate()` keeps the stored comment (a new rating has none); a string sets it, and `null` clears it. A blank string is stored as `null`.
- Rating scales: 1 to 5 in whole steps by default, configurable, and per model through a `ratingScale()` method. Values may have up to 4 decimal places and are checked exactly, without float rounding errors. Every save of a new or changed value is checked, including `save()` and `update()` on the Rating model; changing a scale never rewrites stored ratings.
- Aggregates: `averageRating()` (rounded to 4 decimal places, `null` without ratings), `ratingsCount()`, `ratingsSum()`, `ratingDistribution()`, `ratingsWithComments()`, and the `whereRatedBy()` and `whereRatingAtLeast()` scopes, the latter by average rating.
- `RatingCreated`, `RatingUpdated`, and `RatingRemoved` events, dispatched only when `rate()`, `rateBy()`, `unrate()`, or `unrateBy()` changed a row. Direct writes to the Rating model dispatch Eloquent's own model events only.
- Ratings given and received are deleted with a model that is deleted or force deleted, and kept when it is soft deleted. Configurable with `cleanup_on_delete`.
