<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Database connection
    |--------------------------------------------------------------------------
    |
    | The connection that holds the ratings table: the package migration
    | creates it there, and the Rating model reads and writes it there. Null
    | uses the application's default connection. A rating model that sets its
    | own $connection keeps it. Changing it after the migration ran does not
    | move the existing table.
    |
    */

    'connection' => null,

    /*
    |--------------------------------------------------------------------------
    | Rating model
    |--------------------------------------------------------------------------
    |
    | The model the package reads, writes, and returns. It must be the package
    | Rating model or a subclass of it.
    |
    */

    'model' => \Pharaonic\Laravel\Ratings\Models\Rating::class,

    /*
    |--------------------------------------------------------------------------
    | Ratings table
    |--------------------------------------------------------------------------
    |
    | The table that stores every rating. The package migration creates it
    | with this name, and the Rating model reads and writes it. A rating model
    | that sets its own $table keeps it. Changing it after the migration ran
    | does not rename the existing table.
    |
    */

    'table' => 'ratings',

    /*
    |--------------------------------------------------------------------------
    | Events
    |--------------------------------------------------------------------------
    |
    | Dispatch RatingCreated, RatingUpdated, and RatingRemoved. Inside a
    | database transaction they are dispatched once the outermost transaction
    | commits, and never when it rolls back. Rating::withoutRatingEvents()
    | turns them off for one callback.
    |
    */

    'events' => true,

    /*
    |--------------------------------------------------------------------------
    | Default rating scale
    |--------------------------------------------------------------------------
    |
    | The values a rating may take: min, min + step, min + 2 * step, ... up to
    | max. max - min must be a whole number of steps, and every number may
    | have up to 4 decimal places (0.5, 0.25). A rated model can define its
    | own scale with a ratingScale() method. Changing a scale never rewrites
    | stored ratings: a rating outside the new scale is only refused when its
    | value is written again.
    |
    */

    'min' => 1,

    'max' => 5,

    'step' => 1,

    /*
    |--------------------------------------------------------------------------
    | Clean up on delete
    |--------------------------------------------------------------------------
    |
    | Delete the ratings a model that uses CanRate or HasRatings gave or
    | received when it is deleted. cleanup_on_soft_delete covers a soft
    | delete: off by default, so a restored model keeps its ratings, while
    | ratings deleted on a soft delete do not come back with a restore.
    | cleanup_on_force_delete covers a permanent delete: a force delete, or
    | the delete of a model without SoftDeletes.
    |
    | cleanup_on_delete, the name before 13.2.0, is deprecated but still read:
    | when it is set to false, a permanent delete keeps the ratings.
    |
    */

    'cleanup_on_soft_delete' => false,

    'cleanup_on_force_delete' => true,

];
