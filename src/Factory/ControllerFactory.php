<?php

declare(strict_types=1);

namespace Roombook\Factory;

use DateTimeZone;
use Roombook\Domain\User\UserRepositoryInterface;
use Roombook\Factory\Controller\AuthControllerFactory;
use Roombook\Factory\Controller\AvailabilityControllerFactory;
use Roombook\Factory\Controller\CancelBookingControllerFactory;
use Roombook\Factory\Controller\CreateBookingControllerFactory;
use Roombook\Factory\Controller\ListBookingsControllerFactory;
use Roombook\Factory\Controller\RoomControllerFactory;
use Roombook\Factory\Controller\ScheduleControllerFactory;
use Roombook\Factory\Controller\ShowBookingControllerFactory;
use Roombook\Factory\Controller\StatisticsControllerFactory;
use Roombook\Http\ClientAddressResolver;
use Roombook\Http\ControllerSet;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoRoomRepository;
use Roombook\Services\ClockInterface;
use Roombook\Services\Payment\PaymentGatewayInterface;
use Roombook\Services\Payment\PaymentSettlementService;
use Roombook\Services\Session\SessionInterface;

/**
 * Builds the set of controllers.
 */
final readonly class ControllerFactory
{
    public function __construct(
        private Connection $connection,
        private UserRepositoryInterface $users,
        private SessionInterface $session,
        private ClockInterface $clock,
        private DateTimeZone $timeZone,
        private ClientAddressResolver $clientAddresses,
        private PaymentGatewayInterface $gateway,
        private PaymentSettlementService $payments,
    ) {
    }

    public function createControllers(): ControllerSet
    {
        $rooms = new PdoRoomRepository($this->connection);

        return new ControllerSet(
            AuthControllerFactory::create(
                $this->connection,
                $this->users,
                $this->session,
                $this->clock,
                $this->clientAddresses,
            ),
            RoomControllerFactory::create($this->connection, $rooms),
            CreateBookingControllerFactory::create(
                $this->connection,
                $rooms,
                $this->users,
                $this->clock,
                $this->gateway,
                $this->payments,
            ),
            ListBookingsControllerFactory::create($this->connection),
            ShowBookingControllerFactory::create($this->connection),
            CancelBookingControllerFactory::create($this->connection, $this->clock, $this->payments),
            AvailabilityControllerFactory::create($this->connection, $rooms, $this->clock, $this->timeZone),
            StatisticsControllerFactory::create($this->connection),
            ScheduleControllerFactory::create($this->connection, $this->clock, $this->timeZone),
        );
    }
}
