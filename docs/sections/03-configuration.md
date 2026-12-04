## Configuration

Every setting has a default, so the package works without a configuration file. Publish it with `php artisan vendor:publish --tag=ratings-config` to change one; it lands in `config/pharaonic/ratings.php`.

```php title="config/pharaonic/ratings.php"
return [
    'connection' => null,
    'model' => \Pharaonic\Laravel\Ratings\Models\Rating::class,
    'table' => 'ratings',

    'events' => true,

    'min' => 1,
    'max' => 5,
    'step' => 1,

    'cleanup_on_soft_delete' => false,
    'cleanup_on_force_delete' => true,
];
```

| Key | Default | Description |
| --- | --- | --- |
| `connection` | `null` | The database connection of the ratings table: the migration creates it there, and the package reads and writes it there. `null` is the application's default connection. |
| `model` | `Models\Rating::class` | The model the package reads, writes, and returns: `Pharaonic\Laravel\Ratings\Models\Rating` or a subclass of it. |
| `table` | `'ratings'` | The table the migration creates and the package reads and writes. |
| `events` | `true` | Dispatch `RatingCreated`, `RatingUpdated`, and `RatingRemoved` once the change commits. See [Events](#events). |
| `min` | `1` | The lowest value a rating may take. |
| `max` | `5` | The highest value a rating may take. |
| `step` | `1` | The distance between two allowed values: `min`, `min + step`, `min + 2 * step`, … up to `max`. |
| `cleanup_on_soft_delete` | `false` | Delete the ratings a model gave or received when it is soft deleted. See [Deletes and Soft Deletes](#deletion-and-soft-deletes). |
| `cleanup_on_force_delete` | `true` | Delete them when it is deleted permanently: a force delete, or the delete of a model without `SoftDeletes`. |

`cleanup_on_delete`, the name of `cleanup_on_force_delete` before 10.2.0, is deprecated and still read: set to `false`, it keeps the ratings on a permanent delete, whatever `cleanup_on_force_delete` says. Rename it in a published configuration file.

### The connection and the table

Set `connection` and `table` before the first `php artisan migrate`. Changing them afterwards does not move or rename the existing table: move or rename it with a migration of your own, then change the settings.

```php title="config/pharaonic/ratings.php"
'connection' => 'reviews',
'table' => 'product_ratings',
```

On another connection than your models, everything works except the queries that join the two databases: `whereHas()`-style subqueries, `withCount('ratings')`, and the `whereRatedBy()` and `whereRatingAtLeast()` scopes need both tables on one database.

### Your own Rating model

Set `model` to a subclass of `Pharaonic\Laravel\Ratings\Models\Rating` to add methods, casts, or model events. The package then creates, reads, and returns your model everywhere: `rate()` results, relations, aggregates, cleanup, and events. A `$table` or `$connection` set on the subclass wins over the `table` and `connection` settings, including in the migration.

```php title="app/Models/Rating.php"
namespace App\Models;

use Pharaonic\Laravel\Ratings\Models\Rating as BaseRating;

class Rating extends BaseRating
{
    public function isPositive(): bool
    {
        return $this->value >= 4;
    }
}
```

```php title="config/pharaonic/ratings.php"
'model' => \App\Models\Rating::class,
```

A class that is not `Rating` or a subclass of it throws an `UnexpectedValueException` the first time the package uses it.

### The default scale

`min`, `max`, and `step` are the scale of every rated model that does not define its own. They may be integers, floats, or decimal strings with up to 4 decimal places:

```php title="config/pharaonic/ratings.php"
'min' => 0,
'max' => 10,
'step' => '0.5',
```

`step` must be greater than 0, `max` greater than `min`, and `max - min` a whole number of steps, so that `max` is itself a valid rating. A scale that breaks these rules throws an `UnexpectedValueException` the first time it is used. See [Rating Scales](#rating-scales) for per-model scales and what happens to stored ratings when a scale changes.

### Translations

The package's messages, such as the exception thrown for a value off the scale, follow the application's locale. English and Arabic are included. Publish them to change a message or add a language:

```bash
php artisan vendor:publish --tag=ratings-translations
```

They land in the application's `lang/vendor/ratings/{locale}/messages.php` (`lang_path()`, `resources/lang` on applications that still use it).
