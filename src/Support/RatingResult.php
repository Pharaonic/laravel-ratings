<?php

declare(strict_types=1);

/*
 * Pharaonic\Laravel\Ratings\Support\RatingResult, the name before 11.2.0, is
 * deprecated: use Pharaonic\Laravel\Ratings\ValueObjects\RatingResult. Loading
 * that class defines the old name as its alias; this file lets the autoloader
 * find the old name too.
 */

class_exists(\Pharaonic\Laravel\Ratings\ValueObjects\RatingResult::class);
