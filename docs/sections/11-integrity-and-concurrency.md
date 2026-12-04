## Integrity and Concurrency

Two requests can rate the same model for the same user at the same moment: a double-clicked button, a retried request, two tabs. The package keeps the table and the results correct when they do.

### One rating per pair

The table has a unique index on the rater's and the rated model's type and id. It is what keeps each pair to one rating: when two requests insert the same pair together, the database accepts one insert and refuses the other, and the refused call updates the row the other one created. One call reports `created`; the other reports `updated` or `unchanged`.

The index fits the key limits of MySQL and MariaDB with `utf8mb4` (2,040 bytes, under InnoDB's 3,072), and also serves every query on one model's ratings, aggregates included.

### The last committed write wins

Each write locks the rating's row before it reads what the rating holds. Concurrent writes to one rating therefore run one after the other, and each call's `previous()` is the value the write before it committed:

- no update is lost: every call's change was stored, then replaced only by a later one;
- the stored rating is the one from the call that committed last, which is not always the request that arrived last;
- a call without a comment keeps whatever comment the row has when it writes, even if another request just set it.

### Removal during a write

When another request deletes the rating while `rate()` is writing it, `rate()` creates it again, so its result describes a rating that exists. If the row keeps vanishing (5 times in a row), it throws a `RuntimeException` you can retry, rather than reporting a rating that was not stored.

### Transactions and retries

Each write runs on the rating model's connection:

- outside a transaction of yours, in a transaction of its own. A deadlock, a lock wait timeout, a locked SQLite database, or a MariaDB snapshot conflict (below) runs the transaction again after a short random pause, up to 5 runs in all, whatever mix of errors it meets. The errors are recognized from the database's error code, never from the message;
- inside one, as part of your transaction. Those errors go to you, because the database already rolled your whole transaction back: retry the whole transaction yourself;
- the insert runs in a savepoint, so a refused duplicate leaves your PostgreSQL transaction usable;
- any other database error, including a violation of another unique index of yours, is thrown at once, never retried or hidden.

Every read inside a write uses the write connection, so a lagging read replica cannot hide a rating that was just written.

### MariaDB 11.6 and later

From MariaDB 11.6, `innodb_snapshot_isolation` is on by default. A transaction then cannot lock or change a row that another request changed after the transaction's first read: MariaDB refuses with error 1020 ("Record has changed since last read") and rolls the whole transaction back.

Outside a transaction of yours, the package looks the rating up before its own transaction begins and locks it as the transaction's first read, so this rarely happens, and when it does the write is retried like a deadlock. Inside your transaction, a rating that another request wrote after your transaction's first read cannot be updated: the `QueryException` reaches you with your transaction rolled back (from Laravel 12.29, which treats error 1020 like a deadlock, as an `Illuminate\Database\DeadlockException` that wraps it when it happens in a nested transaction), and retrying the whole transaction succeeds. From Laravel 12.29, `DB::transaction($callback, $attempts)` retries it for you like a deadlock.

### What is tested

The tests run separate PHP processes that write to one pair at the same moment, against SQLite, MySQL 5.7 and 8.4, MariaDB 10.6 and 11.8, and PostgreSQL 16: simultaneous first ratings, updates, value-only updates, removals, and ratings mixed with removals.
