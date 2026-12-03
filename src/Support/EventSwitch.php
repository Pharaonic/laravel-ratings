<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings\Support;

use Illuminate\Support\Facades\Config;

/**
 * Decides whether a change dispatches its rating events: the `events` option,
 * and the scopes opened by Rating::withoutRatingEvents().
 *
 * The decision is taken when the change is made, so a change made inside a
 * scope stays silent when its transaction commits after the scope ended.
 *
 * @internal
 */
final class EventSwitch
{
    private static int $suppressed = 0;

    /**
     * Run the callback with rating events suppressed. Scopes nest, and the
     * previous state comes back even when the callback throws.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function suppress(callable $callback): mixed
    {
        self::$suppressed++;

        try {
            return $callback();
        } finally {
            self::$suppressed--;
        }
    }

    /**
     * Whether a change made now dispatches its event.
     */
    public static function enabled(): bool
    {
        return self::$suppressed === 0 && (bool) Config::get('pharaonic.ratings.events', true);
    }
}
