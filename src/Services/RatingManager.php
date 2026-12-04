<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings\Services;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;
use PDOException;
use Pharaonic\Laravel\Ratings\Events\RatingCreated;
use Pharaonic\Laravel\Ratings\Events\RatingRemoved;
use Pharaonic\Laravel\Ratings\Events\RatingUpdated;
use Pharaonic\Laravel\Ratings\Models\Rating;
use Pharaonic\Laravel\Ratings\Relations\RatingsMorphMany;
use Pharaonic\Laravel\Ratings\Support\EventSwitch;
use Pharaonic\Laravel\Ratings\Support\Transactions;
use Pharaonic\Laravel\Ratings\ValueObjects\RatingResult;
use Pharaonic\Laravel\Ratings\ValueObjects\RatingScale;
use RuntimeException;
use Stringable;
use UnexpectedValueException;

/**
 * The one place that reads and writes ratings, shared by CanRate and HasRatings.
 *
 * Outside a caller's transaction, every write runs in a transaction of its
 * own on the rating model's connection, and runs again, after a short
 * jittered pause, when the database reports a deadlock, a lock wait timeout,
 * a locked SQLite file, or a MariaDB snapshot conflict (error 1020): ATTEMPTS
 * runs at most, one budget for all of them. Laravel is not asked to retry
 * (no attempts are passed to transaction()), because Laravel 12.29+ also
 * retries error 1020 and lines would differ. Inside a caller's transaction
 * the write joins it without a savepoint of its own, and those errors go to
 * the caller: the database already rolled the caller's whole transaction back.
 *
 * Events are dispatched once the outermost transaction on the connection
 * commits (now, when none is open), and never when it rolls back.
 *
 * @internal
 */
final class RatingManager
{
    /**
     * The longest morph type the ratings table stores.
     */
    public const TYPE_LENGTH = 191;

    /**
     * The longest key the ratings table stores.
     */
    public const KEY_LENGTH = 64;

    /**
     * The longest comment, in bytes: what a MySQL TEXT column holds.
     */
    public const COMMENT_BYTES = 65535;

    /**
     * How many times a write runs, at most, when concurrent requests keep
     * getting in its way: one budget shared by every retried database error
     * and by a pair that vanishes under the write.
     */
    private const ATTEMPTS = 5;

    /**
     * The rateable of each rating this class is saving, by object id, so the
     * rating's scale check does not load the model it already has.
     *
     * @var array<int, Model>
     */
    private static array $saving = [];

    /**
     * The configured rating model class.
     *
     * @return class-string<Rating>
     *
     * @throws UnexpectedValueException when pharaonic.ratings.model is not Rating or a subclass
     */
    public static function modelClass(): string
    {
        $class = Config::get('pharaonic.ratings.model');

        if ($class === null || $class === '') {
            return Rating::class;
        }

        if (! is_string($class) || ! is_a($class, Rating::class, true)) {
            throw new UnexpectedValueException(self::message('invalid_model_setting', [
                'class' => Rating::class, 'given' => is_string($class) ? $class : get_debug_type($class),
            ]));
        }

        return $class;
    }

    /**
     * A new instance of the configured rating model.
     */
    public static function newModel(): Rating
    {
        $class = self::modelClass();

        return new $class;
    }

    /**
     * Create or update the pair's rating.
     *
     * The comment is only written when $commentGiven: then a string sets it
     * and null clears it; otherwise an existing comment is kept and a new
     * rating has none.
     *
     * @throws InvalidArgumentException when a model is unsaved, or the value or comment is not valid
     * @throws UnexpectedValueException when the rateable's scale is not valid
     * @throws RuntimeException when a model event cancels the save, or the row keeps being deleted under the write
     */
    public static function rate(Model $rater, Model $rateable, mixed $value, bool $commentGiven, mixed $comment): RatingResult
    {
        $pair = self::pair($rater, $rateable);
        $value = RatingScale::normalize($value);
        RatingScale::for($rateable)->assertAllows($value, $rateable);
        $comment = $commentGiven ? self::comment($comment) : null;

        $result = self::writeInTransactions($pair, $rateable, $value, $commentGiven, $comment);

        [$status, $rating, $previousValue, $previousComment] = $result;

        if ($status === 'created') {
            self::dispatch($rating, new RatingCreated($rating, $rater, $rateable));
        } elseif ($status === 'updated' && $previousValue !== null) {
            self::dispatch($rating, new RatingUpdated($rating, $rater, $rateable, $previousValue, $previousComment));
        }

        return new RatingResult($status, $rating, $previousValue, RatingScale::toNumber($value));
    }

    /**
     * Remove the pair's rating. True when this call deleted it.
     *
     * @throws InvalidArgumentException when a model is unsaved
     */
    public static function unrate(Model $rater, Model $rateable): bool
    {
        $rating = self::find(self::pair($rater, $rateable));

        if ($rating === null) {
            return false;
        }

        $connection = $rating->getConnection();

        // One statement: inside a caller's transaction it needs no savepoint, so
        // a deadlock or snapshot conflict reaches the caller's own handling.
        $runs = 0;
        $deleted = $connection->transactionLevel() > 0
            ? self::delete($rating)
            : (bool) self::retrying($connection, $runs, function () use ($connection, $rating) {
                return $connection->transaction(function () use ($rating) {
                    return self::delete($rating);
                });
            });

        if ($deleted) {
            self::dispatch($rating, new RatingRemoved($rating, $rater, $rateable));
        }

        return $deleted;
    }

    /**
     * The pair's rating, or null. Null when either model is unsaved.
     */
    public static function of(Model $rater, Model $rateable): ?Rating
    {
        if (! self::isPersisted($rater) || ! self::isPersisted($rateable)) {
            return null;
        }

        return self::find(self::pair($rater, $rateable));
    }

    /**
     * Whether the rater rated the rateable. False when either one is unsaved.
     */
    public static function has(Model $rater, Model $rateable): bool
    {
        if (! self::isPersisted($rater) || ! self::isPersisted($rateable)) {
            return false;
        }

        return self::unscoped()->where(self::pair($rater, $rateable))->exists();
    }

    /**
     * The ratings given (rater) or received (rateable) by the model.
     *
     * @template TDeclaringModel of Model
     *
     * @param  TDeclaringModel  $parent
     * @return MorphMany<Rating, TDeclaringModel>
     */
    public static function relation(Model $parent, string $side): MorphMany
    {
        $rating = self::newModel();
        $table = $rating->getTable();

        return new RatingsMorphMany(
            $rating->newQuery(),
            $parent,
            $table.'.'.$side.'_type',
            $table.'.'.$side.'_id',
            $parent->getKeyName()
        );
    }

    /**
     * Limit a ratings query to one rater or rateable. An unsaved model matches nothing.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function constrain(Builder $query, string $side, Model $model): void
    {
        if (! self::isPersisted($model)) {
            $query->whereRaw('0 = 1');

            return;
        }

        [$type, $key] = self::endpoint($model, $side);

        $query->where($query->qualifyColumn($side.'_type'), $type);
        $query->where($query->qualifyColumn($side.'_id'), $key);
    }

    /**
     * The average rating of the rateable, rounded to 4 decimal places, or null when it has none.
     */
    public static function average(Model $rateable): ?float
    {
        $average = self::relation($rateable, 'rateable')->toBase()->avg('value');

        if ($average === null) {
            return null;
        }

        return round(is_numeric($average) ? (float) $average : 0.0, RatingScale::DECIMALS);
    }

    /**
     * The sum of the rateable's ratings: 0 when it has none.
     */
    public static function sum(Model $rateable): int|float
    {
        $sum = RatingScale::fromDatabase(self::relation($rateable, 'rateable')->toBase()->sum('value'));

        return $sum === null ? 0 : RatingScale::toNumber($sum);
    }

    /**
     * How many ratings of each value the rateable received, from one grouped
     * query, by ascending value. Only values that occur are listed.
     *
     * @return array<int|string, int> whole values as int keys, others as decimal strings ('4.5')
     */
    public static function distribution(Model $rateable): array
    {
        $rows = self::relation($rateable, 'rateable')->toBase()
            ->select('value')
            ->selectRaw('count(*) as aggregate')
            ->groupBy('value')
            ->orderBy('value')
            ->get();

        $distribution = [];

        foreach ($rows as $row) {
            $value = RatingScale::fromDatabase(data_get($row, 'value'));

            if ($value === null) {
                continue;
            }

            $key = str_contains($value, '.') ? $value : (int) $value;
            $count = data_get($row, 'aggregate', 0);
            $distribution[$key] = ($distribution[$key] ?? 0) + (is_numeric($count) ? (int) $count : 0);
        }

        return $distribution;
    }

    /**
     * Only the rateables whose average rating, rounded to 4 decimal places as
     * average() rounds it, is at least the minimum. Rateables without ratings never match.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  TModel  $rateable
     *
     * @throws InvalidArgumentException when the minimum is not a number with up to 4 decimal places
     */
    public static function whereAverageAtLeast(Builder $query, Model $rateable, mixed $minimum): void
    {
        $minimum = RatingScale::normalize($minimum, 'minimum_average');
        $relation = self::relation($rateable, 'rateable');
        $ratings = $relation->getRelated()->newQueryWithoutRelationships();
        // A wrapped identifier; Laravel 13 types raw SQL as a literal string.
        /** @var literal-string&non-falsy-string $column */
        $column = 'avg('.$ratings->getQuery()->getGrammar()->wrap($ratings->qualifyColumn('value')).')';

        $average = $relation->getRelationExistenceQuery($ratings, $query, [new Expression($column)]);

        // The subquery's SQL from wrapped identifiers; its values and the minimum stay bindings. Laravel 13 types raw SQL as a literal string.
        /** @var literal-string&non-falsy-string $sql */
        $sql = 'round(('.$average->toSql().'), '.RatingScale::DECIMALS.') >= cast(? as decimal(10, '.RatingScale::DECIMALS.'))';

        $query->whereRaw($sql, array_merge($average->getBindings(), [$minimum]));
    }

    /**
     * Delete the ratings of a model that is being deleted, when the cleanup
     * setting for that kind of delete says so: cleanup_on_soft_delete for a
     * soft delete, cleanup_on_force_delete for a force delete or the delete
     * of a model without SoftDeletes.
     */
    public static function cleanUp(Model $model, string $side): void
    {
        $soft = method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting();

        if (! self::cleansUpOn($soft)) {
            return;
        }

        $key = self::key($model);

        if ($key === null) {
            return;
        }

        self::unscoped()->toBase()
            ->where($side.'_type', $model->getMorphClass())
            ->where($side.'_id', $key)
            ->delete();
    }

    /**
     * Whether a soft delete, or a permanent one, deletes the model's ratings.
     * cleanup_on_delete, the name of cleanup_on_force_delete before it, is
     * still read: false keeps the ratings on a permanent delete.
     */
    private static function cleansUpOn(bool $softDelete): bool
    {
        if ($softDelete) {
            return (bool) Config::get('pharaonic.ratings.cleanup_on_soft_delete', false);
        }

        $legacy = Config::get('pharaonic.ratings.cleanup_on_delete');

        return (bool) Config::get('pharaonic.ratings.cleanup_on_force_delete', true) && ($legacy === null || (bool) $legacy);
    }

    /**
     * A comment as the rating stores it: the string exactly as given, or null
     * for null and for a blank string (empty, or only whitespace).
     *
     * @throws InvalidArgumentException when it is not a string or null, not valid UTF-8, or longer than COMMENT_BYTES
     */
    public static function comment(mixed $comment): ?string
    {
        if ($comment === null) {
            return null;
        }

        if (! is_string($comment)) {
            throw new InvalidArgumentException(self::message('comment_type', ['type' => get_debug_type($comment)]));
        }

        if (trim($comment) === '') {
            return null;
        }

        if (preg_match('//u', $comment) !== 1) {
            throw new InvalidArgumentException(self::message('comment_utf8'));
        }

        if (strlen($comment) > self::COMMENT_BYTES) {
            throw new InvalidArgumentException(self::message('comment_too_long', [
                'length' => (string) strlen($comment), 'max' => (string) self::COMMENT_BYTES,
            ]));
        }

        return $comment;
    }

    /**
     * The model a rating rates, for its scale: the one rate() is saving, the
     * loaded rateable relation when it matches the rating's columns, or the
     * row loaded through the morph map, without global scopes, so a soft
     * deleted rateable is found too.
     *
     * @throws UnexpectedValueException when the rating has no rateable, or it does not exist
     */
    public static function rateableOf(Rating $rating): Model
    {
        if (isset(self::$saving[spl_object_id($rating)])) {
            return self::$saving[spl_object_id($rating)];
        }

        $type = $rating->getAttribute('rateable_type');
        $key = self::keyToString($rating->getAttribute('rateable_id'));

        if (! is_string($type) || $type === '' || $key === null) {
            throw new UnexpectedValueException(self::message('no_rateable'));
        }

        if ($rating->relationLoaded('rateable')) {
            $loaded = $rating->getRelation('rateable');

            if ($loaded instanceof Model && $loaded->getMorphClass() === $type && self::key($loaded) === $key) {
                return $loaded;
            }
        }

        $class = Relation::getMorphedModel($type) ?? $type;

        if (class_exists($class) && is_subclass_of($class, Model::class)) {
            $instance = new $class;
            $found = (new Builder($instance->getConnection()->query()))->setModel($instance)->where($instance->getQualifiedKeyName(), $key)->first();

            if ($found instanceof Model) {
                return $found;
            }
        }

        throw new UnexpectedValueException(self::message('orphaned_rateable', ['type' => $type, 'key' => $key]));
    }

    /**
     * Whether the database refused a row because of a unique index, read from
     * the SQLSTATE and the driver's own error, never from the message Laravel
     * builds, which quotes the statement's bindings.
     */
    public static function isUniqueViolation(QueryException $exception): bool
    {
        [$sqlState, $driverCode, $driverMessage] = self::driverError($exception);

        // PostgreSQL: unique_violation.
        if ($sqlState === '23505') {
            return true;
        }

        if ($sqlState !== '23000') {
            return false;
        }

        // MySQL and MariaDB: ER_DUP_ENTRY, ER_DUP_ENTRY_WITH_KEY_NAME.
        // SQL Server: duplicate key in a unique index or constraint.
        if (in_array($driverCode, [1062, 1586, 2601, 2627], true)) {
            return true;
        }

        // SQLite: SQLITE_CONSTRAINT (19, or SQLITE_CONSTRAINT_UNIQUE 2067 with
        // extended codes) covers every constraint, so its own text decides.
        return in_array($driverCode, [19, 2067], true) && str_starts_with($driverMessage, 'UNIQUE constraint failed: ');
    }

    /**
     * Whether the database refused a row because of the pair's own unique
     * index, {table}_unique_pair, rather than any other index on the table,
     * read from the driver's error text where the database names the index,
     * never from the values it quotes.
     *
     * MySQL and MariaDB end the text with the key name; PostgreSQL names the
     * constraint on its first line, before the DETAIL line that quotes the
     * values; SQL Server names it before the duplicate value; SQLite lists the
     * index's columns as the whole text.
     */
    public static function isPairViolation(QueryException $exception, Rating $rating): bool
    {
        if (! self::isUniqueViolation($exception)) {
            return false;
        }

        [$sqlState, $driverCode, $driverMessage] = self::driverError($exception);
        $table = $rating->getTable();
        $index = preg_quote($table.'_unique_pair', '/');

        if (in_array($driverCode, [1062, 1586], true)) {
            return preg_match("/ for key '(?:[^'.]+\\.)?".$index."'\\z/", $driverMessage) === 1;
        }

        if ($sqlState === '23505') {
            return preg_match('/\\A(?:ERROR:\\s+)?duplicate key value violates unique constraint "'.$index.'"(?:\\R|\\z)/', $driverMessage) === 1;
        }

        if (in_array($driverCode, [2601, 2627], true)) {
            return preg_match("/\\A(?:\\[[^\\]]*\\])*(?:Violation of UNIQUE KEY constraint '".$index."'\\.|Cannot insert duplicate key row in object '[^']*' with unique index '".$index."'\\.)/", $driverMessage) === 1;
        }

        $qualified = $rating->getConnection()->getTablePrefix().$table.'.';
        $columns = implode(', ', array_map(static fn (string $column): string => $qualified.$column, [
            'rateable_type', 'rateable_id', 'rater_type', 'rater_id',
        ]));

        return $driverMessage === 'UNIQUE constraint failed: '.$columns;
    }

    /**
     * Run the write: in the caller's transaction when one is open, otherwise
     * in a transaction of its own, again in a new one when the write ended
     * its transaction after a refused insert (see write()), or when the
     * database refused it with a concurrency error (see retrying()). Both
     * share one budget of ATTEMPTS runs.
     *
     * Outside a caller's transaction, the pair is first looked up without a
     * transaction. When it exists, the write's first read is then the locking
     * one, so the transaction takes no snapshot before it locks the row: with
     * innodb_snapshot_isolation (on by default from MariaDB 11.6), a locking
     * read of a row changed since the transaction's snapshot fails with error
     * 1020 and rolls the whole transaction back.
     *
     * @param  array{rater_type: string, rater_id: string, rateable_type: string, rateable_id: string}  $pair
     * @return array{0: 'created'|'updated'|'unchanged', 1: Rating, 2: int|float|null, 3: string|null}
     *
     * @throws RuntimeException when the pair's row keeps vanishing
     * @throws PDOException when the database keeps refusing the write, or refuses it inside a caller's transaction
     */
    private static function writeInTransactions(array $pair, Model $rateable, string $value, bool $commentGiven, ?string $comment): array
    {
        $connection = self::newModel()->getConnection();

        if ($connection->transactionLevel() > 0) {
            $result = self::write($pair, $rateable, $value, $commentGiven, $comment, false, false);

            // A write that does not own its transaction never gives up the pair.
            return $result ?? throw self::vanished();
        }

        $runs = 0;

        do {
            /** @var array{0: 'created'|'updated'|'unchanged', 1: Rating, 2: int|float|null, 3: string|null}|null $result */
            $result = self::retrying($connection, $runs, function () use ($connection, $pair, $rateable, $value, $commentGiven, $comment) {
                $exists = self::find($pair) !== null;

                return $connection->transaction(function () use ($pair, $rateable, $value, $commentGiven, $comment, $exists) {
                    return self::write($pair, $rateable, $value, $commentGiven, $comment, true, $exists);
                });
            });

            if ($result !== null) {
                return $result;
            }
        } while ($runs < self::ATTEMPTS);

        throw self::vanished();
    }

    /**
     * Run the callback, and run it again while it fails with a concurrency
     * error (see isConcurrencyError()), no caller's transaction is open, and
     * fewer than ATTEMPTS runs were counted in $runs. Every run after a failed
     * one waits a short, growing, jittered pause, so racing writers stop
     * colliding. $runs counts every run, and is shared with the caller's own
     * reruns.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws PDOException when the error is not retried
     */
    private static function retrying(ConnectionInterface $connection, int &$runs, Closure $callback): mixed
    {
        while (true) {
            $runs++;

            try {
                return $callback();
            } catch (PDOException $exception) {
                if ($runs >= self::ATTEMPTS || $connection->transactionLevel() > 0 || ! self::isConcurrencyError($exception)) {
                    throw $exception;
                }
            }

            usleep(random_int(5000, 20000) * $runs);
        }
    }

    /**
     * Whether the database refused a statement because of a concurrent
     * transaction, so the whole transaction may run again: a deadlock
     * (SQLSTATE 40001 or 40P01, MySQL and MariaDB 1213), a lock wait timeout
     * (1205), MariaDB's snapshot conflict (1020), or a busy or locked SQLite
     * database (5, 6). Read from errorInfo only, never from the message, which
     * quotes the bindings. Laravel's DeadlockException, thrown from Laravel 9
     * when such an error ends a nested transaction, is read through the
     * QueryException it wraps.
     */
    public static function isConcurrencyError(PDOException $exception): bool
    {
        $query = $exception instanceof QueryException ? $exception : $exception->getPrevious();

        if (! $query instanceof QueryException) {
            return false;
        }

        [$sqlState, $driverCode] = self::driverError($query);
        $code = is_int($driverCode) || (is_string($driverCode) && ctype_digit($driverCode)) ? (int) $driverCode : null;

        if ($sqlState === '40001' || $sqlState === '40P01') {
            return true;
        }

        if (in_array($code, [1020, 1205, 1213], true)) {
            return true;
        }

        // SQLite: SQLITE_BUSY and SQLITE_LOCKED. No other driver reports these codes.
        return $sqlState === 'HY000' && in_array($code, [5, 6], true);
    }

    /**
     * Whether MariaDB refused a read or write because the row changed since
     * the transaction's snapshot (ER_CHECKREAD, error 1020, raised when
     * innodb_snapshot_isolation is on). MariaDB rolls the whole transaction back.
     */
    public static function isSnapshotConflict(QueryException $exception): bool
    {
        [, $driverCode] = self::driverError($exception);

        return $driverCode === 1020 || $driverCode === '1020';
    }

    /**
     * The SQLSTATE, the driver's error code and the driver's own error text,
     * without the statement and bindings Laravel appends to the message.
     *
     * @return array{0: string, 1: int|string|null, 2: string}
     */
    private static function driverError(QueryException $exception): array
    {
        $errorInfo = is_array($exception->errorInfo) ? $exception->errorInfo : [];
        $sqlState = isset($errorInfo[0]) && is_string($errorInfo[0]) ? $errorInfo[0] : (string) $exception->getCode();
        $driverCode = isset($errorInfo[1]) && (is_int($errorInfo[1]) || is_string($errorInfo[1])) ? $errorInfo[1] : null;

        if (isset($errorInfo[2]) && is_string($errorInfo[2])) {
            return [$sqlState, $driverCode, $errorInfo[2]];
        }

        // No errorInfo: the driver's message, without PDO's "SQLSTATE[...]: ...: code " prefix.
        $previous = $exception->getPrevious();
        $message = $previous instanceof PDOException ? $previous->getMessage() : '';

        return [$sqlState, $driverCode, (string) preg_replace('/\\ASQLSTATE\\[\\w+\\]: [^:]*: (?:\\d+ )?/', '', $message)];
    }

    /**
     * Create, update, or keep the pair's rating, inside the write's transaction.
     *
     * When the pair's unique index refuses the insert and the write owns its
     * transaction, returns null, and rate() runs the write again in a new
     * transaction. On MySQL and MariaDB, the refused insert leaves a
     * shared lock on the row that won; several refused calls that each then
     * ask for the exclusive lock deadlock one another. Ending the transaction
     * lets go of the shared lock, and the next one locks the row exclusively
     * from its first read. Inside a caller's transaction the lock cannot be
     * let go, so the row is locked there and then.
     *
     * @param  array{rater_type: string, rater_id: string, rateable_type: string, rateable_id: string}  $pair
     * @return array{0: 'created'|'updated'|'unchanged', 1: Rating, 2: int|float|null, 3: string|null}|null
     *                                                                                                      the status, the rating, and its value and comment before the write
     */
    private static function write(array $pair, Model $rateable, string $value, bool $commentGiven, ?string $comment, bool $owned, bool $exists): ?array
    {
        self::lockSqlite();

        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            // The first read may come from the transaction's snapshot. After a
            // miss, a locking read returns the row as it is committed now. When
            // the pair existed before the write's own transaction began, the
            // first read is the locking one, so no snapshot comes before it.
            $locked = $attempt > 1 || ($owned && $exists);
            $rating = self::find($pair, $locked);

            if ($rating === null) {
                $rating = self::insert($pair, $rateable, $value, $comment);

                if ($rating !== null) {
                    return ['created', $rating, null, null];
                }

                if ($owned) {
                    return null;
                }

                $rating = self::find($pair, true);

                // Refused, then deleted before it could be read: try again.
                if ($rating === null) {
                    continue;
                }

                $locked = true;
            }

            // Lock the row before reading what it holds, so the previous value
            // is the committed one this write replaces, and a concurrent delete
            // cannot turn the update into a write that changed nothing.
            if (! $locked) {
                $rating = self::find($pair, true);

                if ($rating === null) {
                    continue;
                }
            }

            $previousValue = $rating->value;
            $previousComment = $rating->comment;

            $rating->setAttribute('value', $value);

            if ($commentGiven) {
                $rating->setAttribute('comment', $comment);
            }

            if (! $rating->isDirty()) {
                return ['unchanged', $rating, $previousValue, $previousComment];
            }

            if (! self::save($rating, $rateable)) {
                throw self::cancelled('updated');
            }

            return [$rating->wasChanged() ? 'updated' : 'unchanged', $rating, $previousValue, $previousComment];
        }

        throw self::vanished();
    }

    /**
     * Dispatch the event after the outermost transaction on the rating's
     * connection commits, or now when none is open. A rollback drops it.
     * Whether it is dispatched at all is decided now, when the change is made.
     */
    private static function dispatch(Rating $rating, object $event): void
    {
        if (! EventSwitch::enabled()) {
            return;
        }

        Container::getInstance()->make(Transactions::class)->afterCommit($rating->getConnection(), static function () use ($event): void {
            Event::dispatch($event);
        });
    }

    private static function vanished(): RuntimeException
    {
        return new RuntimeException(self::message('vanished', ['attempts' => (string) self::ATTEMPTS]));
    }

    /**
     * Insert the pair's rating. Null when the pair's unique index refuses it,
     * because another call holds the pair.
     *
     * @param  array{rater_type: string, rater_id: string, rateable_type: string, rateable_id: string}  $pair
     *
     * @throws QueryException when the insert fails for any other reason, such as another unique index
     */
    private static function insert(array $pair, Model $rateable, string $value, ?string $comment): ?Rating
    {
        $rating = self::newModel();
        $rating->forceFill($pair);
        $rating->setAttribute('value', $value);
        $rating->setAttribute('comment', $comment);
        $connection = $rating->getConnection();

        try {
            // Inside a transaction, a savepoint keeps a refused insert from
            // aborting the transaction (PostgreSQL aborts it otherwise).
            $saved = $connection->transactionLevel() > 0
                ? $connection->transaction(function () use ($rating, $rateable) {
                    return self::save($rating, $rateable);
                })
                : self::save($rating, $rateable);
        } catch (QueryException $exception) {
            if (self::isPairViolation($exception, $rating)) {
                return null;
            }

            throw $exception;
        }

        if (! $saved) {
            throw self::cancelled('created');
        }

        return $rating;
    }

    /**
     * On SQLite, take the database's write lock before the write reads.
     *
     * A SQLite transaction that reads first cannot wait for another writer
     * when it then writes: SQLite fails it at once ("database is locked"). An
     * UPDATE that matches no row takes the write lock, waiting for the busy
     * timeout like any write, and changes nothing, so no insert has to be
     * tried, and no model event fired, for a row that may already exist.
     */
    private static function lockSqlite(): void
    {
        $rating = self::newModel();

        if ($rating->getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        $query = self::unscoped($rating)->toBase();

        // A wrapped identifier; Laravel 13 types raw SQL as a literal string.
        /** @var literal-string&non-falsy-string $key */
        $key = $query->getGrammar()->wrap($rating->getKeyName());

        $query->whereRaw('0 = 1')->update([$rating->getKeyName() => new Expression($key)]);
    }

    /**
     * Save the rating, telling its scale check which model it rates.
     */
    private static function save(Rating $rating, Model $rateable): bool
    {
        self::$saving[spl_object_id($rating)] = $rateable;

        try {
            return $rating->save();
        } finally {
            unset(self::$saving[spl_object_id($rating)]);
        }
    }

    /**
     * Delete the rating's row. True when this call deleted it.
     *
     * A query-builder delete, so Eloquent's deleting and deleted model events do not run.
     */
    private static function delete(Rating $rating): bool
    {
        $deleted = self::unscoped($rating)->toBase()
            ->where($rating->getKeyName(), $rating->getKey())
            ->delete() > 0;

        if ($deleted) {
            $rating->exists = false;
        }

        return $deleted;
    }

    /**
     * The pair's rating, read from the write connection so a lagging replica
     * cannot hide a row the statement before just wrote or kept.
     *
     * With $lock, inside a transaction, the read locks the row for update: on
     * MySQL (REPEATABLE READ) a plain read returns the transaction's snapshot,
     * which misses a row another request committed since; a locking read returns
     * it, and keeps it from being changed or deleted before this transaction ends.
     *
     * @param  array{rater_type: string, rater_id: string, rateable_type: string, rateable_id: string}  $pair
     */
    private static function find(array $pair, bool $lock = false): ?Rating
    {
        $query = self::unscoped()->where($pair);
        $query->getQuery()->useWritePdo();

        if ($lock && $query->getQuery()->getConnection()->transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $rating = $query->first();

        return $rating instanceof Rating ? $rating : null;
    }

    /**
     * A query on the ratings table without the model's global scopes, which
     * must not hide the row that holds a pair.
     *
     * @return Builder<Rating>
     */
    private static function unscoped(?Rating $rating = null): Builder
    {
        $rating = $rating ?? self::newModel();

        return (new Builder($rating->getConnection()->query()))->setModel($rating);
    }

    private static function cancelled(string $action): RuntimeException
    {
        return new RuntimeException(self::message('cancelled_'.$action));
    }

    /**
     * The four columns that identify the rating of a pair.
     *
     * @return array{rater_type: string, rater_id: string, rateable_type: string, rateable_id: string}
     */
    private static function pair(Model $rater, Model $rateable): array
    {
        [$raterType, $raterId] = self::endpoint($rater, 'rater');
        [$rateableType, $rateableId] = self::endpoint($rateable, 'rateable');

        return [
            'rater_type' => $raterType,
            'rater_id' => $raterId,
            'rateable_type' => $rateableType,
            'rateable_id' => $rateableId,
        ];
    }

    /**
     * The morph type and key the ratings table stores for the model.
     *
     * @return array{0: string, 1: string}
     *
     * @throws InvalidArgumentException when the model is unsaved, or its type or key does not fit
     */
    private static function endpoint(Model $model, string $side): array
    {
        if (! $model->exists) {
            throw new InvalidArgumentException(self::message('unsaved', [
                'side' => self::message('sides.'.$side), 'model' => get_class($model),
            ]));
        }

        $key = self::key($model);

        if ($key === null) {
            throw new InvalidArgumentException(self::message('no_key', [
                'side' => self::message('sides.'.$side), 'model' => get_class($model),
            ]));
        }

        if (mb_strlen($key) > self::KEY_LENGTH) {
            throw new InvalidArgumentException(self::message('key_too_long', [
                'side' => self::message('sides.'.$side), 'model' => get_class($model),
                'length' => (string) mb_strlen($key), 'max' => (string) self::KEY_LENGTH,
            ]));
        }

        $type = $model->getMorphClass();

        if (mb_strlen($type) > self::TYPE_LENGTH) {
            throw new InvalidArgumentException(self::message('type_too_long', [
                'side' => self::message('sides.'.$side), 'model' => get_class($model),
                'length' => (string) mb_strlen($type), 'max' => (string) self::TYPE_LENGTH,
            ]));
        }

        return [$type, $key];
    }

    /**
     * Whether the model is saved and has a usable key.
     */
    private static function isPersisted(Model $model): bool
    {
        return $model->exists && self::key($model) !== null;
    }

    /**
     * The model key as the string the ratings table stores, or null when it has none.
     */
    private static function key(Model $model): ?string
    {
        return self::keyToString($model->getKey());
    }

    /**
     * A key as the string the ratings table stores, or null when it is not a usable key.
     */
    public static function keyToString(mixed $key): ?string
    {
        if (! is_int($key) && ! is_string($key) && ! $key instanceof Stringable) {
            return null;
        }

        $key = (string) $key;

        return $key === '' ? null : $key;
    }

    /**
     * A package message in the application's current locale, from the
     * ratings::messages translations. Without a translator (the classes used
     * outside a Laravel application), the English message.
     *
     * @param  array<string, string>  $replace
     */
    public static function message(string $key, array $replace = []): string
    {
        if (Container::getInstance()->bound('translator')) {
            $message = Lang::get('ratings::messages.'.$key, $replace);

            return is_string($message) ? $message : $key;
        }

        $messages = require __DIR__.'/../../resources/lang/en/messages.php';
        $message = is_array($messages) ? Arr::get($messages, $key) : null;

        if (! is_string($message)) {
            return $key;
        }

        uksort($replace, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($replace as $name => $value) {
            $message = str_replace(':'.$name, $value, $message);
        }

        return $message;
    }
}
