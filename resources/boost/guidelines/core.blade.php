## Laravel Ratings (pharaonic/laravel-ratings)

Polymorphic ratings between any two Eloquent models: one rating per rater and rated model, with a value on a scale and an optional comment, kept unique by a database index. Boost 2 (Laravel 11.45.3 and later) adds the `ratings-development` skill with the full API, the configuration, events and pitfalls; Boost 1 on Laravel 10 installs this guideline only.

### Conventions

- Add `Pharaonic\Laravel\Ratings\Concerns\CanRate` to the model that rates (it need not be a user) and `Pharaonic\Laravel\Ratings\Concerns\HasRatings` to the model that is rated. A model can use both. Both models must be saved before rating.
- `rate()` / `rateBy()` create or update the pair's one rating and return `Pharaonic\Laravel\Ratings\ValueObjects\RatingResult` (`created()`, `updated()`, `unchanged()`, `previous()`, `current()`, `rating()`). Never insert `Rating` rows yourself to rate.
- Omitting the comment argument keeps the stored comment; a string sets it; `null` or a blank string clears it.
- Values are checked against the rated model's scale (1 to 5 in whole steps by default; override `ratingScale()` on the model). An off-scale value throws `InvalidArgumentException`.
- Read aggregates with the trait methods (`averageRating()`, `ratingsCount()`, `ratingsSum()`, `ratingDistribution()`): they are single SQL queries.
- `RatingCreated`, `RatingUpdated` and `RatingRemoved` are dispatched after the outermost transaction commits, and dropped on rollback.
- Configuration lives in `config/pharaonic/ratings.php` under `pharaonic.ratings.*` (`connection`, `model`, `table`, `events`, `min`, `max`, `step`, `cleanup_on_soft_delete`, `cleanup_on_force_delete`).

### Main features

@verbatim
<code-snippet name="Rate a model and read the result" lang="php">
use Pharaonic\Laravel\Ratings\Concerns\CanRate;
use Pharaonic\Laravel\Ratings\Concerns\HasRatings;

class User extends Authenticatable { use CanRate; }
class Product extends Model { use HasRatings; }

$result = $user->rate($product, 4, 'Nice product');
$result->created();          // true the first time, then updated() or unchanged()
$user->ratingFor($product);  // the Rating model, or null
$user->unrate($product);     // true when this call removed it
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Aggregates and scopes" lang="php">
$product->averageRating();       // 4.25, rounded to 4 decimal places, or null
$product->ratingDistribution();  // [3 => 1, 5 => 2]

Product::whereRatingAtLeast(4)->get();
Product::whereRatedBy($user)->get();
Product::withCount('ratings')->get();
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="A scale of its own" lang="php">
class Course extends Model
{
    use HasRatings;

    public function ratingScale(): array
    {
        return ['min' => 0, 'max' => 10, 'step' => 0.5];
    }
}
</code-snippet>
@endverbatim
