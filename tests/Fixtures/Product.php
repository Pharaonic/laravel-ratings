<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Ratings\Concerns\HasRatings;

/**
 * Is rated on the default scale.
 */
class Product extends Model
{
    use HasRatings;

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
