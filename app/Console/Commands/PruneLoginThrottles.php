<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Auth\LoginRateLimiter;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;

final class PruneLoginThrottles extends Command
{
    protected $signature = 'login-throttles:prune';

    protected $description = 'Delete the login counters whose window has ended';

    public function handle(LoginRateLimiter $rateLimiter, LoggerInterface $logger): int
    {
        $count = $rateLimiter->deleteExpired();
        $logger->info('Expired login counters deleted', ['request_id' => bin2hex(random_bytes(16)), 'count' => $count]);
        $this->line('Deleted login counters: ' . $count);

        return self::SUCCESS;
    }
}
