# Debugging with Xdebug

## Setup

Install the extension, for example with `sudo apt install php-xdebug` on Ubuntu. No change to `php.ini` is needed: environment variables turn on step debugging for one command only.

## PhpStorm

1. In **Settings → PHP → Debug**, check that the Xdebug port is `9003`.
2. Click **Start Listening for PHP Debug Connections** in the toolbar.
3. Set a breakpoint, for example in `BookingCreationService::create()`.
4. Start the server with debugging:

   ```bash
   XDEBUG_MODE=debug XDEBUG_SESSION=1 php -S localhost:8000 -t public public/index.php
   ```

   This starts the same server as `composer serve`, but without Composer. With `composer serve`, Composer is a PHP script too, and PhpStorm can pause inside it before the server starts.

5. Send a request, for example with the `curl` commands in the README. PhpStorm stops at the breakpoint. Accept the incoming connection and map the files if it asks.

Artisan commands work the same way:

```bash
XDEBUG_MODE=debug XDEBUG_SESSION=1 php artisan bookings:complete
```

## Practice

Useful places for breakpoints:

| Place | What to look at |
|---|---|
| `FinishApiResponse::handle()` | The start and end of every request, around the other middleware |
| `ApiSession::userId()` | The session data and the lifetime check |
| `BookingCreationService::create()` | The order of locks, checks and inserts. Pause here and send a second request from a second server to see it wait |
| `DatabaseTransactionManager::runInTransaction()` | What happens after an error and when a retry runs |

A paused request keeps its transaction and locks open. With a lock timeout of 5 seconds, another booking request for the same user or room gets `503` while the first is paused.

Never enable Xdebug in production.
