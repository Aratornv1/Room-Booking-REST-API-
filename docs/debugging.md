# Debugging Notes

Two real bugs that appeared while booking creation was built.

## 1. Simultaneous bookings got 503 instead of 409

### Symptoms

The test that sends 4 identical booking requests at the same time failed. It expected one `201` and three `409 booking_overlap`. Some responses were `503 temporarily_unavailable` instead. No double booking was ever created.

### How the cause was found

1. `503` is returned only for a lock timeout, or after 3 failed attempts of a transaction that hit a deadlock or a serialization failure.
2. In the server log the failing requests took a few seconds, less than the 5 second lock timeout for each of them. This pointed to deadlocks, which PostgreSQL detects after about 1 second (`deadlock_timeout`).
3. To confirm it, the deadlock counter was read before and after one test run:

   ```sql
   SELECT deadlocks FROM pg_stat_database WHERE datname = current_database();
   ```

   It grew by 9: three losing requests, each deadlocked in all 3 attempts.

The transaction locked the room with `FOR SHARE`, so all 4 requests could insert at once. With an exclusion constraint, each insert waits for the other uncommitted rows that conflict with it. The inserts waited for each other in a cycle.

### Fix

The room is now locked with `FOR NO KEY UPDATE`. Bookings of one room run one after another, and the next one gets a clean constraint violation. Bookings of different rooms stay parallel. In the same test run the deadlock counter then grew by 0. The retry remains as a safety net, and the exclusion constraint remains the guarantee against overlaps.

## 2. The test run hung forever

### Symptoms

`composer check` showed one failed test and then made no progress for more than 7 minutes.

### How the cause was found

1. The sessions of the test database were listed while the run was stuck:

   ```sql
   SELECT pid, state, wait_event_type, pg_blocking_pids(pid), query
   FROM pg_stat_activity
   WHERE datname = current_database();
   ```

2. `DROP SCHEMA`, which runs before each test, waited for a lock. `pg_blocking_pids` pointed to a session that was `idle in transaction` after `SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE`. This is the lock that a concurrency test holds to start a race.
3. The test had failed an assertion before it released the lock.
4. The server log explained that first failure. One worker of the PHP built-in server (the same process ID) had accepted both parallel connections and handled them one after another, about 5 seconds each. So the two requests never waited for the lock at the same time, even with `PHP_CLI_SERVER_WORKERS=4`.

### Fix

- The concurrency test rolls back its lock in `tearDown`, which also runs after a failure.
- The test connection sets `lock_timeout`, so a forgotten lock fails the run instead of stopping it.
- Instead of one server with several workers, the tests start 4 separate server processes, and each parallel request goes to its own server.
