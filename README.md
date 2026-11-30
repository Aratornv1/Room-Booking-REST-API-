# roombook

A REST API for booking meeting rooms, written in plain PHP without frameworks or an ORM.

> **Status:** in early development. The HTTP skeleton (router, request, response and error handling) is in place. No API endpoints are implemented yet.

## Goal

Two users must never be able to book the same room for overlapping time, even if their requests arrive at the same moment. A user can have no more than 3 future active bookings, also under simultaneous requests.

## Planned Features

- Registration, login and logout with session authentication and CSRF protection
- Login rate limiting
- Roles: guest, user and admin
- Room management and room availability
- Booking creation with attendees, listing and cancellation
- Room statistics for admins
- An HTML page with today's schedule

## Tech Stack

- PHP 8.3+
- PostgreSQL 15+ through PDO
- Composer with PSR-4 autoloading
- PHPUnit, PHPStan and PHP_CodeSniffer (PSR-12) for development

## Requirements

- Linux (or WSL)
- PHP 8.3 or newer with the `json`, `mbstring`, `pdo` and `pdo_pgsql` extensions
- Composer 2
- PostgreSQL 15 or newer

## Installation

```bash
git clone https://github.com/Aratornv1/Room-Booking-REST-API-.git
cd Room-Booking-REST-API-
composer install
cp .env.example .env
```

Then set the database values in `.env`. Never commit this file. Real environment variables take precedence over the file.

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
bin/migrate          # apply missing migrations
bin/migrate --seed   # also load development data
```

Both commands are safe to run again. The migrations enable the `btree_gist` extension.

Seed data works only when `APP_ENV` is `dev` or `test`. It creates the users `admin@example.com` (admin), `alice@example.com` and `bob@example.com`, all with the password `roombook-dev-password`. Sample bookings are dated relative to the day of the first seeding. Never load this data in production.

To change the schema, add a new file `database/migrations/NNNN_description.sql`. Do not edit applied files, and do not use `BEGIN` or `COMMIT` in them.

## Database Schema

| Table | Content |
|---|---|
| `users` | Accounts with a unique lowercase email, a password hash and a role |
| `rooms` | Unique name, capacity from 1 to 500, active flag |
| `bookings` | Room, owner, title, time in UTC, status and cancellation data |
| `booking_attendees` | Email addresses invited to a booking; the owner counts as an attendee but is not stored here |
| `login_throttles` | Counters for login rate limiting |
| `schema_migrations` | Applied migration versions |

An exclusion constraint rejects overlapping active bookings of one room. Check constraints limit the duration to 15 minutes to 4 hours and keep cancellation data consistent with the status.

## Running the Application

```bash
composer serve
```

The development server listens on `http://localhost:8000`. It does not read `.env` yet. Until endpoints are added, every route returns `404`:

```bash
curl -i http://localhost:8000/api/rooms
```

```json
{"error":{"code":"route_not_found","message":"The route was not found.","details":{}}}
```

## Tests and Code Quality

```bash
composer test      # PHPUnit
composer lint      # PSR-12 check
composer analyse   # PHPStan
composer check     # all of the above
```

Integration tests need a separate database. They **delete all its data**. Create the file `.env.test`, which Git ignores:

```bash
(umask 077; sed -e 's/^APP_ENV=.*/APP_ENV=test/' -e 's/^DB_NAME=.*/DB_NAME=roombook_test/' .env > .env.test)
```

Without this file the integration tests are skipped. They run only when `APP_ENV` is `test` and the database name ends with `_test`. Real environment variables take precedence over the file, so do not export `DB_*` variables for another database in the same shell.

## Project Structure

The planned layout:

```
public/      Single web entry point
src/         Domain, Application, Infrastructure and Http layers
database/    SQL migrations and seed data
bin/         Command-line scripts
tests/       Unit and integration tests
docs/        Design and debugging notes
```
