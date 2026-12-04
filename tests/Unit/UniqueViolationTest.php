<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Pharaonic\Laravel\Ratings\Models\Rating;
use Pharaonic\Laravel\Ratings\Services\RatingManager;

test('only unique violations are recognized', function (string $sqlState, ?int $driverCode, string $message, bool $unique) {
    $pdo = new PDOException('SQLSTATE['.$sqlState.']: Error: '.$driverCode.' '.$message);
    $pdo->errorInfo = [$sqlState, $driverCode, $message];

    $exception = new QueryException('testing', 'insert into "ratings" ...', [], $pdo);

    $this->assertSame($unique, RatingManager::isUniqueViolation($exception));
})->with([
    'mysql duplicate entry' => ['23000', 1062, "Duplicate entry 'x' for key 'ratings_unique_pair'", true],
    'mariadb duplicate entry with key name' => ['23000', 1586, "Duplicate entry 'x' for key 'ratings_unique_pair'", true],
    'mysql not null' => ['23000', 1048, "Column 'rater_id' cannot be null", false],
    'mysql foreign key' => ['23000', 1452, 'Cannot add or update a child row', false],
    'mysql gone away' => ['HY000', 2006, 'MySQL server has gone away', false],
    'pgsql unique violation' => ['23505', 7, 'ERROR:  duplicate key value violates unique constraint "ratings_unique_pair"', true],
    'pgsql not null' => ['23502', 7, 'ERROR:  null value in column "rater_id"', false],
    'sqlite unique' => ['23000', 19, 'UNIQUE constraint failed: ratings.rateable_type, ratings.rateable_id', true],
    'sqlite extended unique' => ['23000', 2067, 'UNIQUE constraint failed: ratings.rateable_type, ratings.rateable_id', true],
    'sqlite not null' => ['23000', 19, 'NOT NULL constraint failed: ratings.rater_id', false],
    'sqlite locked' => ['HY000', 5, 'database is locked', false],
    'sqlsrv duplicate key' => ['23000', 2627, '[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Violation of UNIQUE KEY constraint', true],
    'sqlsrv unique index' => ['23000', 2601, '[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Cannot insert duplicate key row', true],
]);

/*
 * Laravel appends the statement and its bindings to the message, so a value a
 * user chose must never decide what the error is.
 */
test('bindings that quote the magic text are not classified', function (string $sqlState, int $driverCode, string $message) {
    $pdo = new PDOException('SQLSTATE['.$sqlState.']: Error: '.$driverCode.' '.$message);
    $pdo->errorInfo = [$sqlState, $driverCode, $message];

    $exception = new QueryException('testing', 'insert into "ratings" ("rater_type", "comment") values (?, ?)', [
        'Record has changed since last read',
        'UNIQUE constraint failed: ratings.rateable_type, ratings.rateable_id, ratings.rater_type, ratings.rater_id'
            ." for key 'ratings_unique_pair' duplicate key value violates unique constraint \"ratings_unique_pair\"",
    ], $pdo);

    $this->assertStringContainsString('Record has changed since last read', $exception->getMessage());
    $this->assertFalse(RatingManager::isUniqueViolation($exception));
    $this->assertFalse(RatingManager::isPairViolation($exception, new Rating));
    $this->assertFalse(RatingManager::isSnapshotConflict($exception));
})->with([
    'sqlite not null' => ['23000', 19, 'NOT NULL constraint failed: ratings.value'],
    'mysql not null' => ['23000', 1048, "Column 'value' cannot be null"],
    'sqlite locked' => ['HY000', 5, 'database is locked'],
]);

test('without error text the driver message is read without the bindings', function () {
    $notNull = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL constraint failed: ratings.value');
    $notNull->errorInfo = ['23000', 19];
    $unique = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: ratings.slug');
    $unique->errorInfo = ['23000', 19];
    $bindings = ['UNIQUE constraint failed: ratings.slug'];

    $this->assertFalse(RatingManager::isUniqueViolation(new QueryException('testing', 'insert into "ratings" ("comment") values (?)', $bindings, $notNull)));
    $this->assertTrue(RatingManager::isUniqueViolation(new QueryException('testing', 'insert into "ratings" ("comment") values (?)', $bindings, $unique)));
});
