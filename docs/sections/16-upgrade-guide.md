## Upgrade Guide

### From 12.0 to 12.1

No code changes are needed: `composer update pharaonic/laravel-ratings`. These behaviors change:

- **Events wait for your transaction.** Inside a database transaction of yours, `RatingCreated`, `RatingUpdated`, and `RatingRemoved` are now dispatched when your outermost transaction commits, and dropped when it rolls back. Before, they were dispatched before your transaction committed, even when it then rolled back. Outside a transaction nothing changes. If a listener relied on running inside your transaction, move that work into the transaction itself.
- **Events can be turned off.** The new `events` setting (default `true`) and `Rating::withoutRatingEvents()` turn them off everywhere or for one callback. A published `config/pharaonic/ratings.php` without the key keeps events on.
- **Messages are translated.** Exception messages now come from the `ratings::messages` translations and follow the application's locale. The English text is unchanged. Publish them with `php artisan vendor:publish --tag=ratings-translations` to change them.
- **Inside your transaction, no savepoint of its own.** A write inside your transaction joins it directly, so a deadlock, or a MariaDB 11.6+ snapshot conflict (error 1020), reaches your transaction handling as the original `QueryException` (or, from Laravel 12.29, Laravel's `DeadlockException` that wraps it), with your transaction rolled back. Retry the whole transaction.

### First release

12.0.0 is the first release of the Laravel 12 line: there is nothing to upgrade from.
