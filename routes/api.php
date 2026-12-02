<?php

declare(strict_types=1);

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\StatisticsController;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\ShowUnauthorizedAsHtml;
use App\Http\Middleware\StartSessionWhenNeeded;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\Facades\Route;

/*
 * Every route that changes data needs the CSRF middleware, after authentication.
 */

// At most 18 digits, so the value always fits into a 64-bit integer.
Route::pattern('id', '[1-9][0-9]{0,17}');

Route::get('/api/csrf-token', [AuthController::class, 'csrfToken'])
    ->middleware([EncryptCookies::class, StartSessionWhenNeeded::class . ':' . StartSessionWhenNeeded::CREATE]);

Route::middleware([EncryptCookies::class, StartSessionWhenNeeded::class])->group(function (): void {
    Route::post('/api/login', [AuthController::class, 'login'])->middleware(VerifyCsrfToken::class);

    Route::middleware(Authenticate::class)->group(function (): void {
        Route::post('/api/logout', [AuthController::class, 'logout'])->middleware(VerifyCsrfToken::class);

        Route::get('/api/rooms', [RoomController::class, 'index']);
        Route::get('/api/rooms/{id}/availability', [AvailabilityController::class, 'show']);

        Route::get('/api/bookings', [BookingController::class, 'index']);
        Route::get('/api/bookings/{id}', [BookingController::class, 'show']);
        Route::middleware(VerifyCsrfToken::class)->group(function (): void {
            Route::post('/api/bookings', [BookingController::class, 'store']);
            Route::delete('/api/bookings/{id}', [BookingController::class, 'destroy']);
        });

        Route::get('/api/stats/rooms', [StatisticsController::class, 'show'])->middleware(RequireAdmin::class);

        Route::middleware([VerifyCsrfToken::class, RequireAdmin::class])->group(function (): void {
            // Only an admin creates accounts. Open registration would let one person pass the
            // booking limit.
            Route::post('/api/register', [AuthController::class, 'register']);
            Route::post('/api/rooms', [RoomController::class, 'store']);
            Route::patch('/api/rooms/{id}', [RoomController::class, 'update']);
        });
    });

    Route::get('/schedule', [ScheduleController::class, 'today'])
        ->middleware([ShowUnauthorizedAsHtml::class, Authenticate::class]);
});
