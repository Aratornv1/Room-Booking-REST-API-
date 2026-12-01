<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Booking\BookingCompletionService;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;

final class CompleteBookings extends Command
{
    protected $signature = 'bookings:complete';

    protected $description = 'Mark finished bookings as completed';

    public function handle(BookingCompletionService $completion, LoggerInterface $logger): int
    {
        $count = $completion->completeFinished();
        $logger->info('Finished bookings completed', ['request_id' => bin2hex(random_bytes(16)), 'count' => $count]);
        $this->line('Completed bookings: ' . $count);

        return self::SUCCESS;
    }
}
