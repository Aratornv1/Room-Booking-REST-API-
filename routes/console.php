<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Cron runs "php artisan schedule:run" every minute. See deploy/crontab.example.
Schedule::command('payments:reconcile')->everyMinute()->withoutOverlapping(10);
Schedule::command('bookings:complete')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('login-throttles:prune')->hourlyAt(17);
