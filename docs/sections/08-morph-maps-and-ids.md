## Morph Maps and Ids

The `ratings` table stores each side as a morph type and an id, so any two models can rate each other.

### Morph maps

The type is what `getMorphClass()` returns: the class name, or its alias when you register a morph map. Register the aliases before rating anything, or existing rows keep the class names:

```php title="app/Providers/AppServiceProvider.php"
use Illuminate\Database\Eloquent\Relations\Relation;

public function boot()
{
    Relation::morphMap([
        'user' => \App\Models\User::class,
        'product' => \App\Models\Product::class,
    ]);
}
```

### Enforced morph maps

With `Relation::enforceMorphMap()`, every model that rates or is rated needs an alias. Rating with an unmapped model throws Laravel's `ClassMorphViolationException` before anything is written:

```php
Relation::enforceMorphMap([
    'user' => \App\Models\User::class,
    'product' => \App\Models\Product::class,
]);

$user->rate($course, 4); // ClassMorphViolationException: No morph map defined for model [App\Models\Course].
```

### Type length

The type column holds up to 191 characters. A longer class name throws an `InvalidArgumentException` that suggests a morph map alias.

### Integer, UUID, and ULID keys

Ids are stored as strings of up to 64 characters (`rater_id` and `rateable_id`, `varchar(64)`), so integer, UUID, ULID, and other string keys share one table, on either side, with no key type to choose. Relations, eager loading, `whereHas()`, `withCount()`, and both scopes compare the keys as strings, which PostgreSQL requires for integer and UUID columns. An integer key is stored as its decimal digits (`42` as `'42'`).

### String keys and case

The id columns compare keys with the table's collation. SQLite and PostgreSQL compare them case-sensitively. MySQL and MariaDB use the connection's collation, case-insensitive by default (`utf8mb4_unicode_ci`): there, two models of one type whose string keys differ only by case, such as `'abc'` and `'ABC'`, are one rated model, and share one rating per rater, kept with the key it was first written with.

Integer, UUID, and ULID keys are not affected: Laravel writes UUIDs and ULIDs in one case. If your string keys can differ only by case, give the id columns a binary collation before you rate anything, in the `up()` method of a migration of your own:

```php
DB::connection(config('pharaonic.ratings.connection'))->statement('alter table ratings
    modify rater_id varchar(64) collate utf8mb4_bin not null,
    modify rateable_id varchar(64) collate utf8mb4_bin not null');
```
