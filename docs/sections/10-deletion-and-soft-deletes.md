## Deletes and Soft Deletes

When a model that uses `CanRate` or `HasRatings` is deleted permanently, the ratings it gave or received are deleted with it. A model with both traits loses both.

```php
$product->delete(); // its ratings are gone
$user->delete();    // the ratings it gave are gone
```

### Soft deletes

By default a soft delete keeps every rating, so restoring the model brings its ratings back. A force delete removes them:

```php
$post->delete();       // soft delete: ratings kept
$post->restore();      // the same ratings, average included
$post->forceDelete();  // ratings deleted
```

### The cleanup settings

Two settings decide, one for each kind of delete:

| Key | Default | Covers |
| --- | --- | --- |
| `cleanup_on_soft_delete` | `false` | A soft delete. |
| `cleanup_on_force_delete` | `true` | A permanent delete: a force delete, or the delete of a model without `SoftDeletes`. |

Set `cleanup_on_soft_delete` to `true` to delete the ratings as soon as a model is soft deleted. The delete cannot be undone: `restore()` brings the model back without its ratings.

```php title="config/pharaonic/ratings.php"
'cleanup_on_soft_delete' => true,
```

Set `cleanup_on_force_delete` to `false` to keep the ratings of permanently deleted models, for example when you archive them yourself:

```php title="config/pharaonic/ratings.php"
'cleanup_on_force_delete' => false,
```

`cleanup_on_delete`, the name of `cleanup_on_force_delete` before 10.2.0, is deprecated but still read: set to `false`, it keeps the ratings on a permanent delete, whatever `cleanup_on_force_delete` says. It never turns a cleanup on, and does not affect soft deletes.

### What the cleanup does not cover

- It is a bulk delete: no `RatingRemoved` event and no `Rating` model events.
- It runs from the deleted model's `deleted` event, so Laravel's query deletes (`Product::query()->delete()`), raw SQL, and database cascades skip it, and leave ratings that point at missing rows.

To find such orphaned ratings later, check them against their table in chunks:

```php
use App\Models\Product;
use Pharaonic\Laravel\Ratings\Models\Rating;

Rating::query()
    ->where('rateable_type', (new Product)->getMorphClass())
    ->chunkById(500, function ($ratings) {
        $existing = Product::query()
            ->whereIn('id', $ratings->pluck('rateable_id')->all())
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $orphans = $ratings->reject(fn ($rating) => in_array($rating->rateable_id, $existing, true));

        Rating::query()->whereKey($orphans->modelKeys())->delete();
    });
```

Run it from a command or a scheduled job of your own; the package schedules nothing.
