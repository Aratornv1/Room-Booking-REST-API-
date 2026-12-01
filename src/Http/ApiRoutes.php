<?php

declare(strict_types=1);

namespace Roombook\Http;

/**
 * The route table. Every route that changes data needs the CSRF middleware, after authentication.
 */
final class ApiRoutes
{
    public static function createRouter(ControllerSet $controllers, MiddlewareSet $middleware): Router
    {
        $authenticate = $middleware->authenticate;
        $csrf = $middleware->verifyCsrfToken;
        $admin = $middleware->requireAdmin;

        $auth = $controllers->auth;
        $rooms = $controllers->rooms;
        $createBooking = $controllers->createBooking;
        $listBookings = $controllers->listBookings;
        $showBooking = $controllers->showBooking;
        $cancelBooking = $controllers->cancelBooking;

        $router = new Router();
        $router->add('GET', '/api/csrf-token', $auth->csrfToken(...));
        // Only an admin creates accounts. Open registration would let one person pass the booking limit.
        $router->add('POST', '/api/register', $auth->register(...), [$authenticate, $csrf, $admin]);
        $router->add('POST', '/api/login', $auth->login(...), [$csrf]);
        $router->add('POST', '/api/logout', $auth->logout(...), [$authenticate, $csrf]);

        $router->add('GET', '/api/rooms', $rooms->list(...), [$authenticate]);
        $router->add('POST', '/api/rooms', $rooms->create(...), [$authenticate, $csrf, $admin]);
        $router->add('PATCH', '/api/rooms/{id}', $rooms->update(...), [$authenticate, $csrf, $admin]);

        $router->add('GET', '/api/bookings', $listBookings->list(...), [$authenticate]);
        $router->add('POST', '/api/bookings', $createBooking->create(...), [$authenticate, $csrf]);
        $router->add('GET', '/api/bookings/{id}', $showBooking->show(...), [$authenticate]);
        $router->add('DELETE', '/api/bookings/{id}', $cancelBooking->cancel(...), [$authenticate, $csrf]);

        $availability = $controllers->availability->show(...);
        $statistics = $controllers->statistics->show(...);
        $schedule = $controllers->schedule->today(...);

        $router->add('GET', '/api/rooms/{id}/availability', $availability, [$authenticate]);
        $router->add('GET', '/api/stats/rooms', $statistics, [$authenticate, $admin]);
        $router->add('GET', '/schedule', $schedule, [$middleware->showUnauthorizedAsHtml, $authenticate]);

        return $router;
    }
}
