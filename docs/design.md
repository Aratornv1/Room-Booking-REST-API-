# roombook: Design Document

This document was written before the code and is updated when the implementation shows that a decision was wrong. Decisions that the task leaves open are listed in [section 10](#10-decisions).

## 1. Overview

roombook is a REST API for booking meeting rooms, written in plain PHP without frameworks or an ORM. The central guarantee is that active bookings of one room never overlap and that a user never has more than 3 future active bookings, including under simultaneous requests. A booking of a paid room is `pending` until its payment succeeds, and counts as active for both rules.

**Stack:** PHP ^8.5, PostgreSQL 15+ through PDO, native PHP sessions, Composer with PSR-4. Development tools: PHPUnit, PHPStan, PHP_CodeSniffer.

PostgreSQL is chosen over MySQL because it has exclusion constraints, which let the database itself reject overlapping bookings.

## 2. Architecture

```
public/index.php     Single web entry point
src/Domain/          Entities, enums, value objects, domain exceptions, repository interfaces
src/Services/        Application logic: use cases, business rules, validation, rendering
src/Infrastructure/  PDO repositories and readers, migrations runner, sessions, file logger, configuration
src/Http/            Request, Response, Router, middleware, controllers, error handling
src/Factory/         Builds the application and the controllers; connects the layers
database/            migrations/, seeds/
bin/                 migrate, create-admin, complete-bookings, reconcile-payments, prune-login-throttles
tests/               Unit/, Integration/
```

Dependencies point inward: `Http` and `Infrastructure` depend on `Services` and `Domain`, and `Services` depends on `Domain`. `Domain` depends on nothing else. `Http` does not use `Infrastructure`. A unit test checks these rules; only the classes in `Factory` connect all layers, and no layer depends on them. Services receive dependencies through the constructor and depend on interfaces such as `BookingRepositoryInterface`, `RoomRepositoryInterface` and `ClockInterface`. Objects are wired by hand: each class in `Factory/Controller` builds one controller with its services, `ControllerFactory` collects the controllers into a `ControllerSet`, and `ApplicationFactory` builds the rest of the application. The routes are in `Http/ApiRoutes`.

### Services and responsibilities

Each class has one responsibility, so it has one reason to change.

| Folder in `src/Services/` | Content |
|---|---|
| `Auth/`, `Booking/`, `Room/`, `Availability/`, `Statistics/`, `Schedule/` | One service for each job, for example `BookingCreationService`, `BookingReadService` and `BookingCancellationService`; the booking rules; DTOs and the interfaces they need |
| `Validation/` | One validator for each kind of input. Validators return DTOs or value objects, or throw `ValidationException`. They know nothing about HTTP |
| `Rendering/` | Presenters that build the data of a response, and in `Html/` the page renderers and escaping |
| `Payment/` | The payment gateway and store interfaces, and the services that settle and reconcile payments |
| `Session/`, `Logging/` | Interfaces that `Infrastructure` implements |

A controller only connects these parts: it validates the input, calls a service and renders the result. `ErrorHandler` asks `ExceptionMapper` for the status code of an error and `UnhandledExceptionLogger` to record an unexpected one.

### Main domain types

| Type | Kind | Notes |
|---|---|---|
| `Role` | enum | `user`, `admin` |
| `BookingStatus` | enum | `pending`, `active`, `cancelled`, `completed`, `payment_failed`; not stored, `Booking::status()` derives it from the times |
| `TimeSlot` | readonly value object | A valid booking interval |
| `TimeRange` | readonly value object | Any interval with `end > start`; used for free slots, the schedule day and the statistics period |
| `BookingPolicy` | service in `Services/Booking/` | Rules that need context: start in the future and at most 90 days ahead, capacity, booking limit |

`TimeSlot` rejects construction unless all of these hold:

- `end` is after `start`;
- the duration is from 15 minutes to 4 hours inclusive;
- both values have whole-minute precision.

It stores both values in UTC and treats the interval as half-open, `[start, end)`.

"Must start in the future" is **not** a `TimeSlot` invariant. It depends on the current time, and past bookings must still load from the database. `BookingPolicy` checks it with an injected clock. It also checks the booking horizon: the start is at most 90 days (`MAX_DAYS_AHEAD`) after now. Only the start is limited. Without a horizon, a user could hold rooms for any time in the future. The database does not check the horizon.

`TimeRange` is separate because a free interval may be longer than 4 hours.

Domain exceptions extend one base `DomainException` class of the project, for example `BookingOverlapException`, `BookingLimitReachedException`, `RoomCapacityExceededException`, `RoomDisabledException` and `BookingNotCancellableException`. Only `ExceptionMapper` in `Http` maps them to status codes.

## 3. Database Schema

### 3.1 Tables

```sql
CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE users (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(254) NOT NULL UNIQUE CHECK (email = lower(email)),
    password_hash VARCHAR(255) NOT NULL,
    role          VARCHAR(10)  NOT NULL DEFAULT 'user' CHECK (role IN ('user', 'admin')),
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE TABLE rooms (
    id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name       VARCHAR(100) NOT NULL UNIQUE,
    capacity   INTEGER      NOT NULL CHECK (capacity BETWEEN 1 AND 500),
    is_active  BOOLEAN      NOT NULL DEFAULT TRUE,
    price_per_hour_cents INTEGER NOT NULL DEFAULT 0
               CHECK (price_per_hour_cents BETWEEN 0 AND 10000000),
    created_at TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE TABLE bookings (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    room_id      BIGINT       NOT NULL REFERENCES rooms (id) ON DELETE RESTRICT,
    user_id      BIGINT       NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    title        VARCHAR(200) NOT NULL,
    starts_at    TIMESTAMPTZ  NOT NULL,
    ends_at      TIMESTAMPTZ  NOT NULL,
    created_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    activated_at TIMESTAMPTZ  DEFAULT now(),
    cancelled_at TIMESTAMPTZ,
    cancelled_by BIGINT       REFERENCES users (id) ON DELETE RESTRICT,
    completed_at TIMESTAMPTZ,
    amount_cents      INTEGER     NOT NULL DEFAULT 0,
    payment_key       VARCHAR(32) UNIQUE,
    payment_failed_at TIMESTAMPTZ,
    refunded_at       TIMESTAMPTZ,

    CONSTRAINT bookings_duration CHECK (
        ends_at - starts_at BETWEEN INTERVAL '15 minutes' AND INTERVAL '4 hours'
    ),
    CONSTRAINT bookings_cancellation CHECK (
        (cancelled_at IS NULL) = (cancelled_by IS NULL)
    ),
    CONSTRAINT bookings_one_final_state CHECK (
        num_nonnulls(cancelled_at, completed_at, payment_failed_at) <= 1
    ),
    CONSTRAINT bookings_amount CHECK (amount_cents >= 0),
    CONSTRAINT bookings_payment_key CHECK ((amount_cents > 0) = (payment_key IS NOT NULL)),
    CONSTRAINT bookings_activation CHECK (
        activated_at IS NOT NULL
        OR (amount_cents > 0 AND cancelled_at IS NULL AND completed_at IS NULL)
    ),
    CONSTRAINT bookings_payment_failure CHECK (
        payment_failed_at IS NULL OR activated_at IS NULL
    ),
    CONSTRAINT bookings_refund CHECK (
        refunded_at IS NULL OR (cancelled_at IS NOT NULL AND amount_cents > 0)
    ),
    CONSTRAINT bookings_no_overlap EXCLUDE USING gist (
        room_id WITH =,
        tstzrange(starts_at, ends_at, '[)') WITH &&
    ) WHERE (cancelled_at IS NULL AND completed_at IS NULL AND payment_failed_at IS NULL)
);

CREATE TABLE booking_attendees (
    booking_id BIGINT       NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    email      VARCHAR(254) NOT NULL CHECK (email = lower(email)),
    PRIMARY KEY (booking_id, email)
);

CREATE TABLE login_throttles (
    key_hash          CHAR(64)    PRIMARY KEY,
    attempts          INTEGER     NOT NULL CHECK (attempts > 0),
    window_started_at TIMESTAMPTZ NOT NULL
);
```

The trigger `bookings_future_limit` is added by a later migration and is described in section 5.3.

**Booking state.** The state is a set of times, not a status column:

| State | `activated_at` | `cancelled_at`, `cancelled_by` | `completed_at` | `payment_failed_at` |
|---|---|---|---|---|
| pending | empty | empty | empty | empty |
| active | set | empty | empty | empty |
| cancelled | set | set | empty | empty |
| completed | set | empty | set | empty |
| payment_failed | empty | empty | empty | set |

A time answers both whether and when a change happened, so a status column beside it would repeat the information and could disagree with it. In the documents below, an *active* booking has `activated_at` set and no later time. A booking *holds its time* while `cancelled_at`, `completed_at` and `payment_failed_at` are empty: it is active or pending. `activated_at` is stored apart from `created_at`, because the two moments can differ. Migration `0006` made this change, filled `activated_at` of earlier bookings from `created_at` and gave earlier completed bookings the end of the meeting as `completed_at`. Migration `0007` added the payments. The schema above is the result of both.

The migration runner also owns `schema_migrations (version VARCHAR(255) PRIMARY KEY, applied_at TIMESTAMPTZ NOT NULL)`.

### 3.2 Indexes

| Index | Supports |
|---|---|
| `bookings_no_overlap` (GiST, created by the constraint) | Overlap protection; room availability when the query uses the same range expression and the condition for a held time |
| `bookings (user_id, starts_at)` | Own bookings list; future booking count |
| `bookings (starts_at)` | Admin list; today's schedule; statistics |
| `bookings (ends_at) WHERE activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL` | `bin/complete-bookings` |
| `bookings (created_at) WHERE activated_at IS NULL AND payment_failed_at IS NULL` | Pending bookings in `bin/reconcile-payments` |
| `bookings (id) WHERE cancelled_at IS NOT NULL AND amount_cents > 0 AND refunded_at IS NULL` | Open refunds in `bin/reconcile-payments` |

Primary keys and unique constraints create their own indexes. Main queries are checked with `EXPLAIN (ANALYZE, BUFFERS)` on seed data. On very small tables PostgreSQL may correctly prefer a sequential scan.

### 3.3 Normalization and attendees

The schema is in third normal form. The attendee count and booked hours are calculated, not stored.

**The booking owner counts as an attendee.** The owner occupies a seat. The owner is stored only in `bookings.user_id`. `booking_attendees` holds the other people, identified by email, so guests without an account can be invited. Therefore:

```
1 + number of rows in booking_attendees <= rooms.capacity
```

The owner's email and duplicate emails are rejected in the attendee list. Being an attendee does not grant permission to read or cancel the booking.

This capacity rule spans two tables, so the application enforces it while holding a lock on the room row (section 5).

### 3.4 Migrations

Files are named `database/migrations/NNNN_description.sql`. `bin/migrate` takes a PostgreSQL advisory lock, applies missing versions in order, and runs each file together with its `schema_migrations` record in one transaction. Applied files are never edited. Seed data is loaded by `bin/migrate --seed` and is meant for development only.

## 4. API Contract

### 4.1 Conventions

- Request and response bodies are JSON (`application/json; charset=utf-8`). `GET /schedule` is the only HTML page.
- Requests with a body must send `Content-Type: application/json`. The body limit is 64 KB.
- Every response has an `X-Request-ID` header. Session-dependent responses send `Cache-Control: no-store`.
- Successful responses put the result in `data`. Lists also have `meta`: `{"page": 1, "per_page": 20, "total": 42}`.
- Pagination uses `page` (default 1) and `per_page` (default 20, maximum 100).
- Unknown body fields are rejected with `422`. This includes protected fields such as `role`, `user_id` and `status`. Each endpoint also maps only its allowed fields into a DTO.
- Date-times use RFC 3339 with `Z` or an explicit offset, with zero seconds and no fraction: `2026-12-01T10:00:00+02:00`. Responses use UTC with `Z`. Impossible dates such as 30 February are rejected, not rolled over. Years must be from 2000 to 2100, also in `date`. Without a limit, a value such as `9999-12-31T23:00:00-05:00` becomes the year 10000 in UTC, which PHP cannot read back, and a value before the year 1 in UTC is rejected by PostgreSQL. In query strings, `+` must be sent as `%2B`.

Errors always have this format:

```json
{"error": {"code": "booking_overlap", "message": "The room is already booked for this time.", "details": {}}}
```

`details` is always a JSON object, including when it is empty. For validation errors it maps field names to messages.

### 4.2 CSRF token

The API uses the synchronizer token pattern.

1. A client calls `GET /api/csrf-token`. This starts a session, also for a guest, and returns `{"data": {"csrf_token": "..."}}`.
2. The client sends the token in the `X-CSRF-Token` header with every `POST`, `PATCH` and `DELETE` request, **including login**. This prevents login CSRF.
3. A successful login regenerates the session ID, creates a new token and returns it in the response. The old token stops working.
4. Logout destroys the session. A client that needs to continue calls `GET /api/csrf-token` again.

The token is 32 random bytes from `random_bytes()`, encoded as hex and compared with `hash_equals()`.

### 4.3 Request processing order

When a request has several problems, the first failing check decides the response:

1. Route (`404`) and method (`405` with an `Allow` header)
2. Authentication (`401`)
3. CSRF token (`403`)
4. Role (`403`)
5. Body size (`413`), content type (`415`), JSON syntax (`400`)
6. Field validation (`422`)
7. Resource lookup and ownership (`404`)
8. Business rules (`409` or `422`)

The body must be a JSON object.

### 4.4 Error codes

| Status | Code | Meaning |
|---|---|---|
| 400 | `invalid_json` | Malformed JSON or not an object |
| 401 | `unauthenticated` | No valid session |
| 401 | `invalid_credentials` | Wrong email or password (same message for both) |
| 402 | `payment_declined` | The charge was declined; `details.booking_id` names the failed booking |
| 403 | `csrf_token_invalid` | CSRF token missing or wrong |
| 403 | `forbidden` | The role does not allow this action |
| 404 | `route_not_found` | Unknown route |
| 404 | `room_not_found`, `booking_not_found` | Missing resource |
| 405 | `method_not_allowed` | Known route, wrong method |
| 409 | `booking_overlap` | The time is taken |
| 409 | `booking_limit_reached` | The user already has 3 future active bookings |
| 409 | `room_disabled` | The room does not accept bookings |
| 409 | `booking_not_cancellable` | Already cancelled, completed or started |
| 409 | `email_taken`, `room_name_taken` | Unique value already used |
| 413 | `payload_too_large` | Body over the limit |
| 415 | `unsupported_media_type` | Wrong or missing `Content-Type` |
| 422 | `validation_failed` | Invalid, missing or unknown fields or parameters |
| 422 | `room_capacity_exceeded` | Too many attendees |
| 429 | `too_many_login_attempts` | Rate limit; includes `Retry-After` |
| 500 | `internal_error` | Unexpected error; no internal details |
| 503 | `payment_unavailable` | No payment provider is configured |
| 503 | `temporarily_unavailable` | Lock timeout or repeated transaction conflict; includes `Retry-After` |

**Ownership:** when a user requests another user's booking, the API returns `404 booking_not_found`, so it does not reveal that the booking exists. `403` is used for admin-only endpoints.

### 4.5 Endpoints

Any endpoint can also return `500`. The common routing, body and CSRF errors from section 4.3 apply where relevant and are not repeated in every row.

| Method and path | Access | Success | Specific errors |
|---|---|---|---|
| `GET /api/csrf-token` | anyone | 200 | none |
| `POST /api/register` | admin | 201 | 401, 403, 409 `email_taken`, 422 |
| `POST /api/login` | guest | 200 | 401 `invalid_credentials`, 422, 429 |
| `POST /api/logout` | authenticated | 204 | 401 |
| `GET /api/rooms` | authenticated | 200 | 401, 422 |
| `POST /api/rooms` | admin | 201 + `Location` | 401, 403, 409 `room_name_taken`, 422 |
| `PATCH /api/rooms/{id}` | admin | 200 | 401, 403, 404, 409 `room_name_taken`, 422, 503 |
| `GET /api/rooms/{id}/availability?date=` | authenticated | 200 | 401, 404, 422 |
| `POST /api/bookings` | authenticated | 201 or 202 + `Location` | 401, 402 `payment_declined`, 404 `room_not_found`, 409 `booking_overlap` / `booking_limit_reached` / `room_disabled`, 422, 503 |
| `GET /api/bookings` | authenticated | 200 | 401, 422 |
| `GET /api/bookings/{id}` | owner or admin | 200 | 401, 404 |
| `DELETE /api/bookings/{id}` | owner or admin | 204 | 401, 404, 409 `booking_not_cancellable` |
| `GET /api/stats/rooms?from=&to=` | admin | 200 | 401, 403, 422 |
| `GET /schedule` (HTML) | authenticated | 200 | 401 (HTML page) |

`GET /api/csrf-token` and `GET /schedule` are additions to the endpoint list in the task. "Guest" endpoints do not require authentication. A successful login replaces any current session identity.

### 4.6 Request and response details

#### Register and login

```json
POST /api/register
{"name": "Alice", "email": "alice@example.com", "password": "correct horse battery"}

201
{"data": {"id": 5, "name": "Alice", "email": "alice@example.com", "role": "user"}}
```

Name: 1 to 100 characters after trimming. Email: valid, at most 254 characters, stored in lowercase. Password: at least 10 characters and at most 72 bytes, because bcrypt ignores bytes after the 72nd.

Only an admin can call `POST /api/register`. With open registration, one person could make many accounts and pass the booking limit. The new account has the role `user`, and the admin stays logged in. `bin/create-admin` creates the first admin (section 8). There is no endpoint to change a password.

```json
POST /api/login
{"email": "alice@example.com", "password": "correct horse battery"}

200
{"data": {"user": {"id": 5, "name": "Alice", "role": "user"}, "csrf_token": "..."}}
```

#### Rooms

`GET /api/rooms?min_capacity=6&page=1&per_page=20` returns rooms ordered by name, then ID. Users see only active rooms. Admins see all rooms.

```json
{"data": [{"id": 1, "name": "Blue", "capacity": 8, "is_active": true, "price_per_hour_cents": 0}],
 "meta": {"page": 1, "per_page": 20, "total": 1}}
```

`POST /api/rooms` takes `name` (1 to 100 characters), `capacity` (integer, 1 to 500) and optionally `price_per_hour_cents` (integer, 0 to 10000000, default 0 for a free room) and returns `201` with the room.

`PATCH /api/rooms/{id}` takes at least one of `name`, `capacity`, `is_active` and `price_per_hour_cents`, and returns `200` with the room. Disabling a room, reducing its capacity or changing its price does **not** change existing bookings. It affects new bookings only. Rooms are never deleted.

#### Availability

`GET /api/rooms/{id}/availability?date=2026-12-01`

```json
{"data": {"room_id": 1, "date": "2026-12-01", "timezone": "UTC", "is_active": true,
          "free_slots": [{"starts_at": "2026-12-01T00:00:00Z", "ends_at": "2026-12-01T10:00:00Z"},
                         {"starts_at": "2026-12-01T11:00:00Z", "ends_at": "2026-12-02T00:00:00Z"}]}}
```

- `date` means a calendar day in `APP_TIMEZONE` (default `UTC`). The day runs from local midnight to the next local midnight, so it may last 23 or 25 hours when clocks change.
- Rooms are available around the clock. There are no working hours.
- The past is removed from the result. For the current day, the first free slot starts no earlier than now, rounded up to the next minute.
- Gaps shorter than 15 minutes are omitted.
- A disabled room has an empty `free_slots` list.
- A day whose free time would start after the booking horizon has an empty list. On the last day within the horizon, a slot can reach past it, although a booking cannot start there.
- A free slot may be longer than 4 hours. A single booking still may not.

The result is informational. Only `POST /api/bookings` reserves time.

#### Bookings

```json
POST /api/bookings
{"room_id": 1, "title": "Sprint planning",
 "starts_at": "2026-12-01T12:00:00+02:00", "ends_at": "2026-12-01T13:00:00+02:00",
 "attendees": ["bob@example.com", "carol@example.com"]}

201
{"data": {"id": 17, "title": "Sprint planning", "status": "active",
          "amount_cents": 0, "activated_at": "2026-11-20T09:15:00Z", "cancelled_at": null,
          "completed_at": null, "payment_failed_at": null, "refunded_at": null,
          "starts_at": "2026-12-01T10:00:00Z", "ends_at": "2026-12-01T11:00:00Z",
          "room": {"id": 1, "name": "Blue"}, "owner_id": 5,
          "attendees": ["bob@example.com", "carol@example.com"]}}
```

The owner is always the authenticated user. A paid room also needs `payment_token`, 1 to 200 characters (section 5.7). Title: 1 to 200 characters. `attendees` is required, may be empty, and has at most 499 items. Invalid duration, or a start time that is not in the future or is more than 90 days ahead, returns `422 validation_failed`.

`GET /api/bookings` is paginated, ordered by `starts_at` descending, then ID. It includes all statuses and accepts an optional `status` filter. Users get their own bookings and admins get all bookings. The query first selects one page of booking IDs and then joins rooms and attendees. Applying `LIMIT` directly to the joined rows would count attendees instead of bookings.

`DELETE /api/bookings/{id}` is a soft cancel: it sets `cancelled_at` and `cancelled_by`. A booking can be cancelled only while it is `active` and has not started. This applies to admins too. The operation is one conditional update, so two simultaneous cancellations cannot both succeed:

```sql
UPDATE bookings
SET cancelled_at = :cancelled_at, cancelled_by = :cancelled_by
WHERE id = :id AND activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL
  AND starts_at > :now;
```

The service first loads the booking and checks ownership. If the update then changes no row, the result is `409 booking_not_cancellable`.

#### Statistics

`GET /api/stats/rooms?from=2026-12-01T00:00:00Z&to=2027-01-01T00:00:00Z`

Both parameters are required, `to` must be after `from`, and the period is at most 366 days. The query counts `active` and `completed` bookings that overlap `[from, to)`. Pending, cancelled and failed bookings are excluded. Booked hours are clipped to the period. Future active bookings inside the period are included.

```json
{"data": [{"room_id": 1, "room_name": "Blue", "bookings_count": 12, "booked_hours": 18.5}]}
```

```sql
WITH period AS (
    SELECT CAST(:period_from AS timestamptz) AS period_start,
           CAST(:period_to   AS timestamptz) AS period_end
)
SELECT r.id, r.name,
       COUNT(b.id) AS bookings_count,
       COALESCE(SUM(EXTRACT(EPOCH FROM
           LEAST(b.ends_at, p.period_end) - GREATEST(b.starts_at, p.period_start)
       )) FILTER (WHERE b.id IS NOT NULL), 0) / 3600 AS booked_hours
FROM rooms r
CROSS JOIN period p
LEFT JOIN bookings b
       ON b.room_id = r.id
      AND b.activated_at IS NOT NULL
      AND b.cancelled_at IS NULL
      AND b.starts_at < p.period_end
      AND b.ends_at > p.period_start
GROUP BY r.id, r.name
ORDER BY r.name, r.id;
```

The implementation also adds `b.starts_at > period_start - 4 hours` so that the index can skip old bookings (see `explain.md`).

The `FILTER` clause is required. `LEAST` and `GREATEST` ignore `NULL`, so without it a room with no bookings would be reported as booked for the whole period.

#### Schedule page

`GET /schedule` is server-rendered HTML that shows today's active and completed bookings, grouped by active rooms and rooms that have bookings today. "Today" uses `APP_TIMEZONE`. Every authenticated user sees the room name and booked time. Titles and owner names are shown only to the owner and admins, which keeps the rule that users cannot read other users' bookings. All output is escaped with `htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.

## 5. Concurrency Solution

### 5.1 The problem

With "check, then insert", two requests can both run the check before either one inserts. Both see a free slot, and both insert. The same race lets a user go over the booking limit.

There are two separate invariants, and each needs its own protection.

### 5.2 No overlap: exclusion constraint

`bookings_no_overlap` forbids two rows with the same `room_id` and overlapping ranges when both hold their time: active or pending.

- The database enforces it for every writer, whatever the application code does.
- If two transactions insert conflicting rows, the second waits for the first. If the first commits, the second fails with SQLSTATE `23P01`. If the first rolls back, the second continues.
- Half-open ranges `[)` allow 10:00-11:00 and 11:00-12:00.
- Cancelled and failed bookings are outside the `WHERE` condition, so cancelling or a declined payment frees the slot.

The repository converts a `23P01` error from this constraint into `BookingOverlapException`, which becomes `409 booking_overlap`. There is no separate overlap `SELECT` before the insert.

### 5.3 Booking limit: lock the user row

The exclusion constraint cannot count rows. All booking creations by one user are therefore serialized on that user's row.

```
BEGIN ISOLATION LEVEL READ COMMITTED;
SET LOCAL lock_timeout = '5s';

1. SELECT id, email FROM users WHERE id = :user_id FOR NO KEY UPDATE;
2. SELECT capacity, is_active FROM rooms WHERE id = :room_id FOR NO KEY UPDATE;
3. now = clock.now()          -- read after any lock wait
4. Check: slot starts after now, at most 90 days ahead; room is active;
   1 + attendees <= capacity
5. SELECT COUNT(*) FROM bookings
   WHERE user_id = :user_id AND cancelled_at IS NULL AND completed_at IS NULL
     AND payment_failed_at IS NULL AND starts_at > :now;
   If the count is 3 or more, fail with booking_limit_reached.
6. INSERT INTO bookings ...;  -- the exclusion constraint checks overlap;
                              -- a paid booking is stored as pending
7. INSERT INTO booking_attendees ...;

COMMIT;
```

Any failure rolls back the whole transaction.

- **Why this works:** a second request of the same user waits at step 1 until the first transaction ends. In `READ COMMITTED`, every statement gets a new snapshot, so the count in step 5 includes the booking that the first transaction committed.
- **Why not `REPEATABLE READ` here:** the snapshot is fixed by the first query and stays for the whole transaction. After waiting for the lock, the count could still use old data. Changing the isolation level requires revisiting this design.
- **Why `FOR NO KEY UPDATE`:** it blocks other holders of the same lock but not the `FOR KEY SHARE` locks that foreign key checks take.
- **Why lock the room:** an admin `PATCH` of the room must wait, so capacity and `is_active` cannot change between the check and the commit. The lock also makes bookings of one room run one after another, which prevents the deadlocks described in section 5.4. Bookings of different rooms stay parallel.
- **The room lock is not the overlap protection.** The exclusion constraint is, also for code that does not take the lock.
- **Lock order:** user first, then room. A room update locks only the room. It runs in the same kind of transaction as a booking, so section 5.4 applies to it too.

A "future active booking" is one that holds its time and has `starts_at > now`, so a pending one counts. A meeting in progress does not count. The limit applies to admins too.

**Rule for new code:** every operation that can increase a user's number of future active bookings must take the same user lock. Today only booking creation can do that.

**Safety net in the database:** the trigger `bookings_future_limit` keeps the limit for writers that skip the application. It runs before a row becomes an active booking or an active booking changes its owner or start. For a future start, it takes the same user lock, counts the other future active bookings and rejects the fourth with SQLSTATE `23514`. The application still checks first, so the repository maps this error only as a fallback to `409 booking_limit_reached`.

- The trigger compares with the database clock, not with the application clock.
- Its count needs `READ COMMITTED`. In `REPEATABLE READ`, a writer that waited for the lock could still count old data.
- A bulk load of data over the limit must disable the trigger, as `database/explain/explain.sql` does.
- The migration does not check existing rows.

### 5.4 Deadlocks and timeouts

Simultaneous conflicting inserts under an exclusion constraint can produce a deadlock (`40P01`) instead of `23P01`. The first design used a shared room lock (`FOR SHARE`). With 4 simultaneous requests, the inserts deadlocked again and again, and requests used up all attempts and got `503` instead of `409` (see `debugging.md`). The exclusive room lock prevents this.

The retry stays as a safety net. The application runs the **whole** transaction again, at most 3 attempts in total, for `40P01` and `40001`. If all attempts fail, or the lock wait times out (`55P03`), the response is `503 temporarily_unavailable`.

### 5.5 Alternatives considered

| Alternative | Reason not chosen |
|---|---|
| Check with `SELECT`, then `INSERT` | Has a race |
| `SERIALIZABLE` isolation | Correct if all related transactions use it and retry, but protection is less visible and failures are more frequent under load |
| Lock the room row and check overlap only in PHP | Protects only code paths that remember the lock |
| Shared room lock with the exclusion constraint | Simultaneous inserts deadlock repeatedly |
| Advisory locks | Work, but are only a convention between code paths |
| One row per time slot with a unique key | Forces a fixed time grid and many rows per booking |

### 5.6 Verification

- Send real HTTP requests in parallel with `curl_multi`. Each request goes to its own server process. `PHP_CLI_SERVER_WORKERS` is not enough, because one worker of the built-in server can accept two connections and handle them one after another.
- **Use different sessions**, also for requests of the same user. PHP's file session handler locks the session, so requests that share a session run one after another.
- To force the race, a separate test connection locks the room row with `FOR UPDATE`, the test sends both requests, waits until `pg_stat_activity` shows both as waiting for a lock, and releases the lock. For the limit test, the test connection locks the user row instead, and the requests use **different rooms**, so only the user lock, in the application or in the trigger, can protect the limit.
- Where the order matters, the test starts the second request only when the first one waits, so they queue in a known order.
- Each protection was removed once on purpose to check that a test then fails. Since the trigger was added, the HTTP limit test also passes without the lock in the application. Separate database tests cover the lock in the trigger.
- Room update tests: a booking that waits for a disabling update gets `409 room_disabled`; a disabling update that waits for a booking keeps that booking; an update that waits too long gets `503`.
- Cancellation test: two simultaneous cancellations give one `204` and one `409 booking_not_cancellable`.
- Overlap test: exactly one `201`, one `409 booking_overlap`, and one row.
- Limit test: a user with 2 future bookings sends two requests; exactly one `201`, one `409 booking_limit_reached`, and 3 rows.
- A further test repeats an uncontrolled race of 4 requests 15 times.

### 5.7 Payments

The charge is a call to another system, so no database transaction can cover it. It runs between two transactions:

```
1. Transaction (section 5.3): check the rules, insert the booking as pending. COMMIT.
2. Charge with the payment key. No transaction, no lock.
3. One conditional update:  paid      -> activated_at
                            declined  -> payment_failed_at, response 402
                            no answer -> nothing, response 202
```

Why the charge is outside the transaction:

- A rollback cannot return money.
- The transaction runs again after a deadlock, which would charge again.
- Other requests for the room would wait for the payment provider and get `503` after the lock timeout.

The pending booking holds the time during the charge. The exclusion constraint rejects every other booking for that time **before** its charge, so only one person pays for a time. A declined payment frees the time, and the failed row stays in the history.

**Failures between the steps.** If the answer is lost, the process stops or the update fails, the booking stays pending. The money may be taken, so the application must not free the time by itself. `bin/reconcile-payments` calls `PaymentGatewayInterface::finalize` for pending bookings older than 120 seconds. It returns the final result, and for an unknown key it first blocks the key, so a charge that is still on its way is refused. Without that, a late charge could take money for a time that already belongs to somebody else. If the provider cannot be reached, the booking stays pending.

Updates of the payment state change a row only while it is still in the earlier state, so a request and the script can record the same result at the same time.

**Refunds.** Cancellation first commits `cancelled_at`, which frees the time, and then asks for a full refund. `refunded_at` is set after the confirmation. Cancelled paid bookings without it are open refunds, which the script repeats. The provider returns the money of a key only once. A pending booking cannot be cancelled, so a cancellation never races with a charge.

**Provider.** The application depends on `PaymentGatewayInterface`: `isAvailable`, `charge`, `finalize` and `refund`, all safe to repeat with the same key. A real provider must support these, including the blocking of a key or an equal cancellation of a payment. There is no real provider yet. `SimulatedPaymentGateway` serves `APP_ENV` `dev` and `test` and keeps its records in a file; `PaymentGatewayFactory` gives every other environment `UnavailablePaymentGateway`, which rejects paid bookings with `503` before anything is stored. The card is represented by a token. Card numbers never reach the application, and the token is neither stored nor logged.

## 6. Security

| Measure | Design | Why |
|---|---|---|
| SQL injection | Native prepared statements (`PDO::ATTR_EMULATE_PREPARES = false`) for every value; sort columns are fixed in code | Input never becomes SQL |
| Passwords | `password_hash()` with `PASSWORD_DEFAULT`, `password_verify()`, rehash when needed | A database leak does not expose plain passwords |
| Login timing | Verify against a dummy hash when the email is unknown | Reduces account discovery by timing |
| Session cookie | `HttpOnly`, `Secure`, `SameSite=Lax`, path `/`; strict mode and cookies only | Limits theft and cross-site use |
| Session fixation | `session_regenerate_id(true)` after login | A known old ID becomes useless |
| Session lifetime | 30 minutes idle, 8 hours maximum, checked by the application | Limits the use of a stolen session |
| CSRF | Section 4.2 | Other sites cannot change data for the user |
| Accounts | Only an admin creates them; the first admin comes from `bin/create-admin` | One person cannot pass the booking limit with many accounts |
| Session files | Rate limits in the web server (section 6.2) | Slows attempts to fill the disk |
| Authorization | Checked on the server for every action; the user and role are loaded from the database on each request | Client data is never trusted |
| Mass assignment | Allowed-field list and readonly DTOs | `role`, `user_id` and `status` cannot be set |
| XSS | Escape all HTML output; `Content-Security-Policy: default-src 'self'` | Stored text cannot run as script |
| Headers | `X-Content-Type-Options: nosniff` | Prevents content type guessing |
| Secrets | Environment variables; `.env.example` is committed, `.env` is not | Secrets stay out of Git |
| Errors | Generic message to the client; details only in logs | No internal information leaks |

`PDO::ATTR_ERRMODE` is `PDO::ERRMODE_EXCEPTION`. With native prepared statements, each named placeholder is used once per query.

Registration returns `409 email_taken`, which reveals that an account exists. Only admins see this response.

For local development, HTTPS is recommended. Clients differ in whether they send `Secure` cookies over `http://localhost`.

### 6.1 Login rate limiting

There are two fixed 15-minute windows: 5 attempts per pair of email and IP address, and 20 attempts per IP address. `key_hash` is a SHA-256 hash of the key type and its values.

The IP address is `REMOTE_ADDR`. `X-Forwarded-For` is read only when `REMOTE_ADDR` is in `TRUSTED_PROXIES`, which is empty by default. Without this setting, all users behind a reverse proxy would share one limit; trusting the header from anyone would let a client choose its address. Each proxy appends the address it saw, so `ClientAddressResolver` reads the header from the end and takes the first address that is not a trusted proxy. It stops at a value that is not an IP address and keeps the last accepted one.

The IP counter is checked first. When it is over the limit, the request fails at once, so a blocked address cannot add a row for each new email. `bin/prune-login-throttles` deletes the rows whose window has ended.

Each attempt is counted **before** the password check, with one atomic statement, so parallel requests cannot pass the limit:

```sql
INSERT INTO login_throttles AS t (key_hash, attempts, window_started_at)
VALUES (:key_hash, 1, :now_insert)
ON CONFLICT (key_hash) DO UPDATE SET
    attempts = CASE WHEN t.window_started_at <= :cutoff_attempts
                    THEN 1 ELSE t.attempts + 1 END,
    window_started_at = CASE WHEN t.window_started_at <= :cutoff_window
                             THEN :now_reset ELSE t.window_started_at END
RETURNING attempts, window_started_at;
```

A returned count above the limit gives `429` with `Retry-After`. A successful login deletes the email-and-IP counter but not the IP counter. The counter update is committed independently of the rest of the login.

This design limits guessing from one address. It does not stop an attack on one account from many addresses.

### 6.2 Session files

A request without a valid session can create a session file. `GET /api/csrf-token` without a cookie creates one, and so does any route that reads the session when the cookie has an unknown ID, because in strict mode PHP starts a new session. PHP's garbage collection removes files that were not used for 8 hours, which does not stop many requests in a shorter time. The limit belongs in the web server, which can reject a request before PHP runs: `deploy/nginx.conf.example` limits all requests per address, and the token endpoint more strictly. The application has no such limit, and a limit per address does not stop many addresses.

## 7. Logging and Errors

- The application creates a request ID for each request, returns it in `X-Request-ID` and adds it to every log entry. IDs sent by clients are not used.
- Logs are JSON lines in `var/log/` with time, level, request ID, method, path, status, duration and user ID.
- Request bodies, headers and cookies are not logged. Passwords, CSRF tokens and session IDs never appear in logs. Exception traces are logged without argument values (`zend.exception_ignore_args=On`).
- One error handler converts exceptions into the error format. Unknown exceptions are logged and returned as `500 internal_error`. `display_errors` is off.
- The log directory is writable only by the application user and group (`0750`, files `0640`). The web server and cron must use compatible users or a shared group; with a shared group that needs write access, use `0770` and files `0660`.

## 8. Command-Line Scripts and Configuration

`bin/complete-bookings` is safe to run repeatedly:

```sql
UPDATE bookings SET completed_at = :completed_at
WHERE activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL
  AND ends_at <= :now;
```

Cron runs it every 5 minutes. A finished booking can therefore stay `active` for a short time. This does not affect the limit or new bookings, because both consider only future times.

`bin/reconcile-payments` runs every minute and finishes payments and refunds (section 5.7). It is safe to run repeatedly.

`bin/prune-login-throttles` runs every hour and deletes the login counters whose window has ended. An attempt that restarts a window at the same moment keeps its row, because PostgreSQL checks the condition again after waiting for the row.

`bin/create-admin <email> <name>` creates an admin. It reads the password from standard input, so it is not in the shell history or the process list, and hides the typing on a Unix terminal. It uses the same validation as the API. It works in every `APP_ENV` and never changes an existing account. It exits with code 2 for wrong arguments and 1 for other errors.

Environment variables: `APP_ENV`, `APP_TIMEZONE`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `LOG_PATH`, `SESSION_PATH`, `TRUSTED_PROXIES`, `PAYMENT_LEDGER_PATH`. Integration tests use a separate database and must refuse to run unless `APP_ENV=test` and the database name ends with `_test`.

## 9. Testing Strategy

| Level | Scope |
|---|---|
| Unit (no database) | `TimeSlot` boundaries (14, 15, 240 and 241 minutes), time zones, `BookingPolicy` with a fake clock (start equal to now, start at and past the horizon, capacity equal to and above the limit), accepted years, the address of the client, the login limit, availability gaps, the price of a booking, the simulated payment provider |
| Integration (test database) | All endpoints, status codes, error format, permissions, CSRF, protected fields, rate limit, adjacent bookings, rebooking after cancellation, statistics for an empty room and for partial overlap, a trusted and an untrusted proxy, `bin/create-admin`, `bin/prune-login-throttles` and `bin/reconcile-payments` as real processes; every result of a charge and a refund; that the charge runs after the commit and without locks; that the loser of a race is not charged |
| Concurrency | Section 5.6 |

CI runs PHP_CodeSniffer (PSR-12), PHPStan and PHPUnit with a PostgreSQL service.

## 10. Decisions

| # | Question | Decision |
|---|---|---|
| 1 | Database | PostgreSQL |
| 2 | Does the owner count as an attendee? | Yes |
| 3 | Who can be an attendee? | Any email address; no account needed |
| 4 | How is the CSRF token received? | Extra endpoint `GET /api/csrf-token`; new token in the login response |
| 5 | Response for another user's booking | `404`, not `403` |
| 6 | When can a booking be cancelled? | Only before it starts, also for admins |
| 7 | Does a meeting in progress count toward the limit? | No |
| 8 | Does the limit apply to admins? | Yes |
| 9 | Time zone for `date` and "today" | `APP_TIMEZONE`, default `UTC` |
| 10 | Room working hours | None |
| 11 | Disabling a room or reducing capacity | Existing bookings stay unchanged |
| 12 | What do users see on the schedule page? | All booked times; titles and owners only for their own bookings |
| 13 | How does a person log in to view `/schedule` in a browser? | Through the API from the same browser. The task requires no HTML login form, so none is added. |
| 14 | Who creates accounts? | An admin. A company email domain with email verification was the alternative; it needs a mail service |
| 15 | How far ahead can a booking start? | 90 days |
| 16 | When is `X-Forwarded-For` trusted? | Only from the addresses in `TRUSTED_PROXIES`; none by default |
| 17 | Where are requests that create sessions limited? | In the web server |
| 18 | Which years do dates accept? | 2000 to 2100 |
| 19 | How is the state of a booking stored? | As the times `activated_at`, `cancelled_at`, `completed_at` and `payment_failed_at`; the API still returns `status` |
| 20 | When is a booking charged? | After a pending booking took the time, outside the transaction |
| 21 | What does a room cost? | A price per hour in the smallest unit of one currency, rounded up for the booking; 0 means free |
| 22 | What is refunded on cancellation? | The whole amount, if cancelled before the start |
| 23 | Which payment provider is used? | A simulated one in `dev` and `test`; none elsewhere until a real one is connected |
