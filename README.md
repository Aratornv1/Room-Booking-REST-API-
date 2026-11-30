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

Then set the database values in `.env`. Never commit this file.

Database setup instructions will be added together with the migrations.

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
