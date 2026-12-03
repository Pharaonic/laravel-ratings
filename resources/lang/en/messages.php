<?php

declare(strict_types=1);

return [

    'sides' => [
        'rater' => 'rater',
        'rateable' => 'rateable',
    ],

    'numbers' => [
        'rating' => 'rating',
        'stored_rating' => 'stored rating',
        'minimum_average' => 'minimum average',
        'min' => 'min',
        'max' => 'max',
        'step' => 'step',
    ],

    'unsaved' => 'The :side [:model] is not saved: save it before it rates or is rated.',

    'no_key' => 'The :side [:model] has no usable primary key.',

    'key_too_long' => 'The key of the :side [:model] is :length characters long; the ratings table stores keys of up to :max characters.',

    'type_too_long' => 'The morph type of the :side [:model] is :length characters long; the ratings table stores types of up to :max characters. Register a shorter alias with Relation::morphMap().',

    'invalid_model_setting' => 'The pharaonic.ratings.model setting must name :class or a subclass of it, not [:given].',

    'comment_type' => 'The comment must be a string or null, not :type.',

    'comment_utf8' => 'The comment must be valid UTF-8.',

    'comment_too_long' => 'The comment is :length bytes long; a comment may have up to :max bytes.',

    'no_rateable' => 'The rating has no rateable_type and rateable_id, so its rating scale is unknown.',

    'orphaned_rateable' => 'The rateable [:type] [:key] of the rating does not exist, so its rating scale is unknown. Delete the orphaned rating, or point it at an existing model.',

    'vanished' => 'The rating was deleted while it was being written, :attempts times in a row. Try again.',

    'cancelled_created' => 'A model event cancelled saving the rating, so it was not created.',

    'cancelled_updated' => 'A model event cancelled saving the rating, so it was not updated.',

    'missing_value' => 'A rating needs a value.',

    'table_exists' => 'The [:table] table already exists, so pharaonic/laravel-ratings cannot create it. Set pharaonic.ratings.table to another name, or move the existing table out of the way.',

    'scale_sources' => [
        'model' => 'The ratingScale() of [:model]',
        'config' => 'The pharaonic.ratings min, max and step settings',
    ],

    'scale_not_array' => ':source must be an array with min, max and step, not :type.',

    'scale_missing_key' => ':source must have a [:key] key.',

    'scale_invalid_number' => ':source: :message',

    'scale_step' => ':source: the step must be greater than 0.',

    'scale_range' => ':source: max must be greater than min.',

    'scale_steps' => ':source: max - min must be a whole number of steps, so that max is a valid rating.',

    'scale_description' => ':min to :max in steps of :step',

    'not_on_scale' => 'The rating [:value] is not on the rating scale of [:model]: :scale.',

    'number_type' => 'The :what must be an integer, a float, or a decimal string, not :type.',

    'number_format' => 'The :what must be a decimal number such as 4 or 4.5, not [:value].',

    'number_decimals' => 'The :what [:value] has more than :decimals decimal places.',

    'number_range' => 'The :what [:value] is out of range: it may have up to :digits whole digits.',

    'number_finite' => 'The :what must be a finite number, not [:value].',

];
