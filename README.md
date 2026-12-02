# roombook

A REST API for booking meeting rooms without double booking, built with Laravel and PostgreSQL.

## Goal

Two users must never be able to book the same room for overlapping time, even if their requests arrive at the same moment. A user can have no more than 3 future active bookings, also under simultaneous requests.

## Features

- Accounts created by admins, login and logout with session authentication and CSRF protection
- Login rate limiting
- Roles: guest, user and admin
- Room management and room availability
- Booking creation with attendees, listing and cancellation
- Paid rooms: payment, refund on cancellation and a simulated payment provider for development
- Room statistics for admins
- An HTML page with today's schedule
- Error reporting to Sentry without private data

## Tech Stack

- PHP ^8.5 and Laravel 13
- PostgreSQL 15+
- Sentry (`sentry/sentry-laravel`), optional at run time
- PHPUnit, PHPStan with Larastan, and PHP_CodeSniffer (PSR-12) for development

## Requirements

- Linux or WSL for a server. The tests also run on Windows
- PHP ^8.5 (8.5 or a newer 8.x version) with the `curl`, `mbstring`, `openssl`, `pdo` and `pdo_pgsql` extensions
- Composer 2
- PostgreSQL 15 or newer

## Installation

```bash
git clone https://github.com/Aratornv1/Room-Booking-REST-API-.git
cd Room-Booking-REST-API-
composer install
cp .env.example .env
php artisan key:generate
```

Then set the database values in `.env`. Never commit this file. Real environment variables take precedence over the file.

`APP_KEY` encrypts the session cookie. Keep it secret. A new key ends all sessions. The web server and the scheduler must be able to write to `storage/` and `bootstrap/cache/`.

### Moving From the Version Without Laravel

The new version needs an **empty database**: its migrations cannot upgrade the old schema, and there is no tool to move the data. In `.env`, `DB_NAME` is now `DB_DATABASE`, `DB_USER` is `DB_USERNAME`, `APP_TIMEZONE` is `ROOMBOOK_TIMEZONE`, `SESSION_PATH` is `SESSION_FILES`, `APP_ENV=dev` is `local`, and `APP_KEY` is new. Add an empty line `APP_KEY=` to your old `.env`, then run `php artisan key:generate`: the command only fills in an existing line. Replace the old crontab lines. The URLs, the JSON of the responses and the error codes did not change. These details did:

- `Cache-Control` is `no-store, private`.
- A `GET` route also answers `HEAD`, and the `Allow` header of a `405` lists it.
- The session cookie is encrypted, so clients log in again.

## Database Setup

Create a database user and two databases. The first command asks for a new password.

```bash
sudo -u postgres createuser --pwprompt roombook
sudo -u postgres createdb --owner=roombook --encoding=UTF8 roombook
sudo -u postgres createdb --owner=roombook --encoding=UTF8 roombook_test
sudo -u postgres psql -c "REVOKE CONNECT, TEMPORARY ON DATABASE roombook, roombook_test FROM PUBLIC;"
```

Set `DB_PASSWORD` in `.env`, then apply the migrations:

```bash
php artisan migrate          # apply missing migrations
php artisan migrate --seed   # also load development data
```

Both commands are safe to run again. The migrations enable the `btree_gist` extension. With `APP_ENV=production`, add `--force`.

Seed data works only when `APP_ENV` is `local` or `testing`. It creates the users `admin@example.com` (admin), `alice@example.com` and `bob@example.com`, all with the password `roombook-dev-password`. Sample bookings are dated relative to the day of the first seeding. Never load this data in production.

### First Admin

Only an admin can create accounts, so create the first admin on the server:

```bash
php artisan admin:create admin@company.example "Admin Name"
# Password:
# Created the admin admin@company.example.
```

The password is read from standard input, never from an argument, so it does not appear in the shell history or in the process list. On Windows, the typed password is visible. The command also works in production. It does not change an existing account.

To change the schema, add a new migration with `php artisan make:migration`. Do not edit applied files. Write constraints and triggers in SQL, as the existing migrations do.

## Database Schema

| Table | Content |
|---|---|
| `users` | Accounts with a unique lowercase email, a password hash and a role |
| `rooms` | Unique name, capacity from 1 to 500, active flag, price per hour |
| `bookings` | Room, owner, title, time in UTC, the times of its state changes, who cancelled, and the payment |
| `booking_attendees` | Email addresses invited to a booking; the owner counts as an attendee but is not stored here |
| `login_throttles` | Counters for login rate limiting |
| `migrations` | Applied migrations |

An exclusion constraint rejects overlapping bookings of one room that hold their time: the active and the pending ones. A trigger rejects a fourth future one of a user. Check constraints limit the duration to 15 minutes to 4 hours and reject impossible combinations of the state and payment fields.

There is no status column. A booking is cancelled if `cancelled_at` is set, completed if `completed_at` is set, and failed if `payment_failed_at` is set. Without those, it is active if `activated_at` is set, and pending if not.

## Running the Application

```bash
composer serve
```

The development server listens on `http://localhost:8000`. It is for local development only. Session files are stored in `storage/framework/sessions/`, or in `SESSION_FILES` if it is set. This directory must be writable and private to the application user.

The session cookie is `Secure`. Use HTTPS outside local development. Clients differ in whether they send such a cookie to `http://localhost`.

## API

Requests with a body are JSON objects with `Content-Type: application/json`. Every `POST`, `PATCH` and `DELETE` request needs the session cookie and the `X-CSRF-Token` header.

| Method and path | Access | Success | Errors |
|---|---|---|---|
| `GET /api/csrf-token` | anyone | 200 | |
| `POST /api/register` | admin | 201 | 400, 401, 403, 409, 413, 415, 422 |
| `POST /api/login` | guest | 200 | 400, 401, 403, 413, 415, 422, 429 |
| `POST /api/logout` | authenticated | 204 | 401, 403 |
| `GET /api/rooms` | authenticated | 200 | 401, 422 |
| `POST /api/rooms` | admin | 201 | 400, 401, 403, 409, 413, 415, 422 |
| `PATCH /api/rooms/{id}` | admin | 200 | 400, 401, 403, 404, 409, 413, 415, 422, 503 |
| `POST /api/bookings` | authenticated | 201, 202 | 400, 401, 402, 403, 404, 409, 413, 415, 422, 503 |
| `GET /api/bookings` | authenticated | 200 | 401, 422 |
| `GET /api/bookings/{id}` | owner or admin | 200 | 401, 404 |
| `DELETE /api/bookings/{id}` | owner or admin | 204 | 401, 403, 404, 409 |
| `GET /api/rooms/{id}/availability?date=` | authenticated | 200 | 401, 404, 422 |
| `GET /api/stats/rooms?from=&to=` | admin | 200 | 401, 403, 422 |
| `GET /schedule` (HTML) | authenticated | 200 | 401 |

Any endpoint can also return `500`. Unknown routes return `404`, and a wrong method returns `405`.

### Example

```bash
# 1. Get a token. curl stores the session cookie in cookies.txt.
curl -c cookies.txt -b cookies.txt http://localhost:8000/api/csrf-token
# {"data":{"csrf_token":"<token>"}}

# 2. Log in as an admin, here the one from the seed data. The session ID and the token change.
curl -c cookies.txt -b cookies.txt http://localhost:8000/api/login \
  -H 'Content-Type: application/json' -H 'X-CSRF-Token: <token>' \
  -d '{"email":"admin@example.com","password":"roombook-dev-password"}'
# {"data":{"user":{"id":1,"name":"<name>","role":"admin"},"csrf_token":"<admin token>"}}

# 3. Create an account. The response status is 201, and the admin stays logged in.
curl -c cookies.txt -b cookies.txt http://localhost:8000/api/register \
  -H 'Content-Type: application/json' -H 'X-CSRF-Token: <admin token>' \
  -d '{"name":"Carol","email":"carol@example.com","password":"correct horse battery"}'
# {"data":{"id":4,"name":"Carol","email":"carol@example.com","role":"user"}}

# 4. Log out. The response status is 204.
curl -c cookies.txt -b cookies.txt -X POST http://localhost:8000/api/logout \
  -H 'X-CSRF-Token: <admin token>'
```

`cookies.txt` contains a session ID. Delete it after use.

Errors have one format:

```json
{"error":{"code":"csrf_token_invalid","message":"The CSRF token is missing or invalid.","details":{}}}
```

Account rules: a name of 1 to 100 characters, a valid email of at most 254 characters, and a password of at least 10 characters and at most 72 bytes. Other fields, such as `role`, are rejected. An account created through the API always has the role `user`. There is no endpoint to change a password yet, so the admin knows the password that they set.

All dates in requests must be in the years 2000 to 2100. The dates in the examples below are illustrations: a real booking must start within 90 days.

### Rooms

`GET /api/rooms?min_capacity=6&page=1&per_page=20` returns rooms ordered by name. All parameters are optional; `per_page` is at most 100. Users see only active rooms, and admins see all.

```json
{"data":[{"id":1,"name":"Blue","capacity":8,"is_active":true,"price_per_hour_cents":0}],"meta":{"page":1,"per_page":20,"total":1}}
```

`POST /api/rooms` with `{"name":"Blue","capacity":8}` returns 201, a `Location` header and the room:

```json
{"data":{"id":1,"name":"Blue","capacity":8,"is_active":true,"price_per_hour_cents":0}}
```

`PATCH /api/rooms/{id}` takes at least one of `name`, `capacity`, `is_active` and `price_per_hour_cents`, for example `{"is_active":false}`, and returns 200 with the room:

```json
{"data":{"id":1,"name":"Blue","capacity":8,"is_active":false,"price_per_hour_cents":0}}
```

Names are unique and have 1 to 100 characters. The capacity is from 1 to 500. `price_per_hour_cents` is optional in `POST`, from 0 to 10000000, in the smallest unit of one currency; 0, the default, means free. Rooms are disabled, never deleted. Disabling a room, reducing its capacity or changing its price does not change existing bookings.

### Bookings

`POST /api/bookings`:

```json
{"room_id":1,"title":"Sprint planning","starts_at":"2030-12-01T12:00:00+02:00","ends_at":"2030-12-01T13:00:00+02:00","attendees":["bob@example.com"]}
```

Response `201` with a `Location` header:

```json
{"data":{"id":1,"title":"Sprint planning","status":"active","amount_cents":0,"activated_at":"2030-11-20T09:15:00Z","cancelled_at":null,"completed_at":null,"payment_failed_at":null,"refunded_at":null,"starts_at":"2030-12-01T10:00:00Z","ends_at":"2030-12-01T11:00:00Z","room":{"id":1,"name":"Blue"},"owner_id":2,"attendees":["bob@example.com"]}}
```

`GET /api/bookings?status=active&page=1&per_page=20` returns `200`, newest start first. All parameters are optional. Users get their own bookings, admins get all.

```json
{"data":[{"id":1,"title":"Sprint planning","status":"active","amount_cents":0,"activated_at":"2030-11-20T09:15:00Z","cancelled_at":null,"completed_at":null,"payment_failed_at":null,"refunded_at":null,"starts_at":"2030-12-01T10:00:00Z","ends_at":"2030-12-01T11:00:00Z","room":{"id":1,"name":"Blue"},"owner_id":2,"attendees":["bob@example.com"]}],"meta":{"page":1,"per_page":20,"total":1}}
```

`GET /api/bookings/1` returns `200` with one booking:

```json
{"data":{"id":1,"title":"Sprint planning","status":"active","amount_cents":0,"activated_at":"2030-11-20T09:15:00Z","cancelled_at":null,"completed_at":null,"payment_failed_at":null,"refunded_at":null,"starts_at":"2030-12-01T10:00:00Z","ends_at":"2030-12-01T11:00:00Z","room":{"id":1,"name":"Blue"},"owner_id":2,"attendees":["bob@example.com"]}}
```

Another user's booking gives `404`, the same as a missing one:

```json
{"error":{"code":"booking_not_found","message":"The booking was not found.","details":{}}}
```

`DELETE /api/bookings/1` with the `X-CSRF-Token` header cancels a booking and returns `204` without a body. The booking stays in the history.

`status` is `pending`, `active`, `cancelled`, `completed` or `payment_failed`. It follows from the times, and the `status` query parameter accepts the same values. A booking of a free room is `active` at once.

Rules:

- Times need a time zone, whole minutes and `Z` or an offset. They are stored and returned in UTC.
- A booking lasts from 15 minutes to 4 hours.
- A booking starts in the future, at most 90 days from now.
- Bookings of one room do not overlap. 10:00-11:00 and 11:00-12:00 are allowed.
- **The owner counts as an attendee.** `attendees` lists only the guests, by email, and must not include the owner. The owner and guests together fit into the room capacity.
- A user, also an admin, can have at most 3 future active or pending bookings. A meeting in progress does not count.
- Only an active booking that has not started can be cancelled, also by an admin.

Error codes: `booking_overlap`, `booking_limit_reached`, `room_disabled`, `booking_not_cancellable` (409), `payment_declined` (402), `room_capacity_exceeded`, `validation_failed` (422), `room_not_found`, `booking_not_found` (404), `payment_unavailable`, `temporarily_unavailable` (503, retry later).

### Payments

A booking of a paid room needs `payment_token` in `POST /api/bookings`. The token stands for a card; card numbers never reach the application, and the token is not stored. The amount is the price per hour times the duration, rounded up. A free room ignores the token.

1. A transaction checks the rules and stores the booking as `pending`. From now on it holds the time, so another request for that time gets `409` and is never charged.
2. After the commit, without any lock, the application charges the amount.
3. The result decides the booking:

| Result of the charge | Booking | Response |
|---|---|---|
| Paid | `active` | `201` with the booking |
| Declined | `payment_failed`, the time is free again | `402` `payment_declined`, with `details.booking_id` |
| No answer | stays `pending` | `202` with the booking; read it again later |

The charge is not part of the transaction: a rollback cannot return money, a retry after a deadlock would charge twice, and other requests would wait for the bank while the room is locked. Every payment has its own key, so the provider does not take money twice for it.

If the answer is lost or the process stops, `payments:reconcile` asks the provider about pending bookings that are older than 2 minutes. If the provider has no charge, it also blocks the key, so a late request cannot take money for a time that was freed.

Cancelling a paid booking returns the whole amount. The time is free at once. `refunded_at` is set when the provider confirms the refund; until then `payments:reconcile` tries again. A pending booking cannot be cancelled.

**There is no real payment provider yet.** With `APP_ENV` `local` or `testing`, a simulated one takes no money and keeps its records in `PAYMENT_LEDGER_PATH` (default `storage/app/private/payments/ledger.jsonl`). With any other `APP_ENV`, a booking of a paid room gets `503` `payment_unavailable`. Never run a public server with `APP_ENV=local`: everyone could book paid rooms for free.

| Test token | Effect |
|---|---|
| `tok_success` | Paid |
| `tok_lost_response` | Paid, but the answer is lost: `202`, and reconciliation activates the booking |
| `tok_no_connection` | The provider is not reached: `202`, and reconciliation fails the booking |
| any other | Declined |

To connect a real provider, implement `PaymentGatewayInterface` and return it from `PaymentGatewayFactory`.

### Availability

`GET /api/rooms/{id}/availability?date=2030-12-01`

```json
{"data":{"room_id":1,"date":"2030-12-01","timezone":"UTC","is_active":true,"free_slots":[{"starts_at":"2030-12-01T00:00:00Z","ends_at":"2030-12-01T10:00:00Z"},{"starts_at":"2030-12-01T11:00:00Z","ends_at":"2030-12-02T00:00:00Z"}]}}
```

`date` is a day in `ROOMBOOK_TIMEZONE` (default `UTC`). Rooms are open around the clock. Past time and gaps shorter than 15 minutes are left out. A disabled room has no free slots. A day that starts more than 90 days from now has none either. On the last day within that limit, a free slot can reach past it, but a booking cannot start there. The result does not reserve time.

### Statistics

`GET /api/stats/rooms?from=2030-12-01T00:00:00Z&to=2031-01-01T00:00:00Z`

```json
{"data":[{"room_id":1,"room_name":"Blue","bookings_count":12,"booked_hours":18.5}]}
```

The period is at most 366 days. Active and completed bookings that overlap it are counted; pending, cancelled and failed ones are not. Hours are limited to the period. In a query string, write `+` in an offset as `%2B`.

### Schedule Page

`GET /schedule` is an HTML page with today's active and completed bookings by room, in `ROOMBOOK_TIMEZONE`. Everyone who is logged in sees the booked times. Titles and owner names are shown to the owner and admins only. There is no login form: log in through `POST /api/login` from the same browser, for example with the developer console while `/schedule` is open:

```js
const { data } = await (await fetch('/api/csrf-token')).json();
await fetch('/api/login', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': data.csrf_token },
  body: JSON.stringify({ email: 'alice@example.com', password: 'roombook-dev-password' }),
});
location.reload();
```

The browser must keep the `Secure` cookie, so use HTTPS or a browser that treats `http://localhost` as secure.

## How Double Booking Is Prevented

1. **The database rejects overlaps.** An exclusion constraint forbids two active or pending bookings of one room with overlapping `[start, end)` ranges. The application does not check with a `SELECT` before the insert, because two requests could both pass such a check.
2. **A user row lock protects the limit.** Every booking transaction first locks the user with `FOR NO KEY UPDATE`. A second request of the same user waits, and then counts the booking of the first. This needs the `READ COMMITTED` isolation level. A database trigger takes the same lock and checks the limit again, also for writers that skip the application.
3. **A room row lock keeps the room stable.** It stops changes of capacity and active state until commit, and makes bookings of one room run one after another. Without that, simultaneous inserts deadlocked under the constraint.

Deadlocks and serialization failures are retried up to 3 times. A lock wait longer than 5 seconds gives `503`. Concurrency tests send real simultaneous requests to several server processes. Details are in [docs/design.md](docs/design.md), section 5.

## Security

| Measure | Why |
|---|---|
| Eloquent and the query builder bind all values | Input never becomes SQL |
| `password_hash()` and `password_verify()` | Plain passwords are never stored |
| `HttpOnly`, `Secure`, `SameSite=Lax`, encrypted session cookie | Limits theft and cross-site use of the session |
| New session ID after login | Prevents session fixation |
| Sessions end after 30 idle minutes or 8 hours | Limits the use of a stolen session |
| CSRF token on every request that changes data, also login | Other sites cannot act for the user |
| Only an admin creates accounts | One person cannot pass the booking limit with many accounts |
| `X-Forwarded-For` is read only from the proxies in `TRUSTED_PROXIES` | A client cannot choose the address that the login limit counts |
| A blocked address adds no new login counters, and a scheduled task deletes old ones | Slows the growth of the counter table |
| A session starts only for `GET /api/csrf-token` or a cookie that the application made | Other requests cannot create session files |
| Rate limits in the web server | Slows attempts to fill the disk with session files |
| 5 login attempts per email and IP, 20 per IP, in 15 minutes; successful logins count toward the IP limit | Slows password guessing, also with parallel requests |
| Unknown fields are rejected | A client cannot set protected values |
| Roles are checked on the server, and the user is loaded on each request | A client cannot grant itself permissions, and role changes apply at once |
| Ownership is checked for every booking; others get 404 | Users cannot read or cancel foreign bookings, or learn that they exist |
| Same login error for a wrong password and an unknown email | Login does not show which accounts exist |
| Internal errors are hidden from clients | No internal details leak |
| All HTML output is escaped, with a `default-src 'self'` Content Security Policy | Stored text cannot run as script |
| Secrets come from environment variables; `.env` is not committed | Passwords stay out of the repository |
| Sentry gets errors only, filtered before they leave the server | Private data stays on the server |
| Logs never contain request bodies, headers, passwords, tokens or session IDs | A leaked log does not give access to accounts |

## Deployment

### Reverse Proxy

The login limit counts attempts per client address. If a reverse proxy sends requests to PHP over HTTP, every request has the address of the proxy, so all users share one limit. Name the proxy in `.env`:

```ini
TRUSTED_PROXIES=10.0.0.10
```

The value is a list of IP addresses separated by commas; ranges are not supported. Only a request from one of these addresses may name the client in `X-Forwarded-For`. The application takes the last address in the header that is not a trusted proxy, because a client can put any text before it. The proxy must add the header, in nginx with `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`.

Keep the value empty if nginx runs PHP through FastCGI, because PHP then gets the address of the client. If nginx itself is behind another proxy, you can instead set the address in nginx with `set_real_ip_from` and `real_ip_header`, and also keep the value empty.

### Rate Limits

`GET /api/csrf-token` creates a session file for every request without a valid cookie. Other requests do not create one. Files that were not used for 8 hours are deleted from time to time, but many requests in a shorter time can fill the disk. The application does not limit these requests, so limit them in the web server. [deploy/nginx.conf.example](deploy/nginx.conf.example) allows 10 requests per second from one address, and 20 per minute to the token endpoint, each with a short burst. A rejected request gets status 429 from nginx, without the JSON error format. A limit per address does not stop an attacker who uses many addresses.

## Scheduled Tasks

| Command | Runs | What it does |
|---|---|---|
| `php artisan bookings:complete` | every 5 minutes | Sets `completed_at` of active bookings that have ended |
| `php artisan payments:reconcile` | every minute | Finishes payments without an answer and repeats refunds that were not confirmed |
| `php artisan login-throttles:prune` | every hour | Deletes the login counters whose 15-minute window has ended |

All of them are safe to run repeatedly. A finished booking can stay `active` for a few minutes. This does not affect new bookings or the limit, which look only at future times. An `unresolved` payment in the report of `payments:reconcile` means that the provider could not be reached or did not confirm a refund. If the number stays above 0, check the error log.

Laravel's scheduler runs them. Open `crontab -e` as the application user and add the line from [deploy/crontab.example](deploy/crontab.example) with the real path. `php artisan schedule:list` shows the next runs. The commands read `.env` from the project directory, so they work with the empty environment of cron. A command that fails exits with a code other than 0 and writes the error to the log and to Sentry.

## Logging

The application writes JSON lines to `LOG_PATH` (default `storage/logs/app.log`). Every request gets one entry with the request ID, method, path, status, duration and user ID. Unexpected errors add an entry with the same request ID and a stack trace without argument values. The request ID is also in the `X-Request-ID` response header.

```json
{"time":"2030-12-01T10:00:00Z","level":"info","message":"Request handled","request_id":"4f9c0d6a1b2e8f7a9c3d5e1f0a2b4c6d","method":"POST","path":"/api/bookings","status":201,"duration_ms":12,"user_id":2}
```

**Errors also have their own file**, `error.log` next to the main log, or `ERROR_LOG_PATH`. A payment without an answer adds the error `Payment result unknown`, and an unconfirmed refund adds `Refund not confirmed`, both with the booking ID.

Request bodies, headers, cookies and query strings are never logged. For a database error, the log has only the first line of the message: the query and the next lines can have the values of a row, such as an email or a password hash. Messages of other unexpected exceptions are logged, so code must not put secrets into them. If a file cannot be written, entries go to the PHP error log.

### Permissions

The application creates the log directory with mode `750` and a new log file with `640`. If the web server and cron run as different users, give them a shared group that can write both:

```bash
sudo chgrp -R <shared-group> storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2770 {} +
sudo chmod 660 storage/logs/*.log
```

The set-group-ID bit keeps the group on new files. The application creates a new log file with mode `640`, so after deleting or rotating a log, create the new file with mode `660` first.

## Sentry

Set the DSN of your Sentry project in `.env`, then send a test event:

```ini
SENTRY_LARAVEL_DSN=https://<key>@<organization>.ingest.sentry.io/<project>
```

```bash
php artisan sentry:test
```

Without a DSN nothing is sent. Three kinds of events are sent:

- unexpected errors, which give status `500`
- failures of Artisan commands, also of scheduled ones
- errors of the log that are not exceptions, such as `Payment result unknown`

Refusals that are a normal answer, such as `401`, `402`, `404`, `409`, `422` and `503`, are not sent.

**An event has** the exception class and stack trace without argument values, the message, the environment, the route pattern, and the tags `request_id`, `booking_id` or `artisan_command`. With the request ID you find the matching entries in the local log.

**An event does not have** the URL, query string, headers, cookies, request body, IP address, user, breadcrumbs, SQL, or the host name. A database error is sent only as its code, such as `Database error (SQLSTATE 23505)`. In other messages, emails, password hashes and long tokens are replaced. `App\Monitoring\SentryEventScrubber` removes all of this right before an event leaves the server, and the privacy settings are fixed in `config/sentry.php`, not in `.env`. Traces, logs and metrics are off. The replacement of text in messages covers only those patterns, so code must not put other private data into exception messages.

An event is sent while the request waits, for at most about 2 seconds, so an outage of Sentry does not stop the application. The tests send their events to a local server and check what arrives.

## Tests and Code Quality

```bash
composer test      # PHPUnit
composer lint      # PSR-12 check
composer analyse   # PHPStan
composer check     # all of the above
```

GitHub Actions runs the same checks on pull requests and on `main`, with PHP 8.5 and PostgreSQL 15 and 18. In CI a skipped test fails the run.

Integration tests need a separate database. They start several local PHP servers. They **delete all its data**. Create the file `.env.testing`, which Git ignores:

```bash
(umask 077; sed -e 's/^APP_ENV=.*/APP_ENV=testing/' -e 's/^DB_DATABASE=.*/DB_DATABASE=roombook_test/' .env > .env.testing)
```

Without a database name, the integration tests are skipped. They run only when `APP_ENV` is `testing` and the database name ends with `_test`. Real environment variables take precedence over the file, so do not export `DB_*` variables for another database in the same shell. The tests never read `.env` themselves, and they never send events to your Sentry project.

## Project Structure

```
app/Domain/        Entities, value objects, domain exceptions and repository interfaces
app/Services/      Business rules and use cases, without the framework
app/Repositories/  Eloquent and query builder implementations
app/Models/        Eloquent models
app/Http/          Controllers, form requests, middleware and the session
app/Rules/         Validation rules
app/Exceptions/    The error format of the API
app/Console/       Artisan commands
app/Monitoring/    Sentry
routes/            API routes and the schedule
database/          Migrations, seed data and the query plan script
config/            Laravel configuration
deploy/            Cron and nginx examples
tests/             Unit and integration tests
docs/              Design, debugging, query plans and Xdebug notes
```

More documentation: [design](docs/design.md), [debugging notes](docs/debugging.md), [query plans](docs/explain.md) and [Xdebug setup](docs/xdebug.md).
