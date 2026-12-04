<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Ratings\Concerns\CanRate;
use Pharaonic\Laravel\Ratings\Concerns\HasRatings;

/**
 * A free-form string key, compared case-sensitively by its own table.
 */
class CodeModel extends Model
{
    use CanRate;
    use HasRatings;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
