<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Payment\PaymentReconciliationService;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;

final class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Finish payments without an answer and repeat unconfirmed refunds';

    public function handle(PaymentReconciliationService $reconciliation, LoggerInterface $logger): int
    {
        $report = $reconciliation->reconcile();
        $counts = [
            'activated' => $report->activated,
            'failed' => $report->failed,
            'refunded' => $report->refunded,
            'unresolved' => $report->unresolved,
        ];
        $logger->info('Payments reconciled', ['request_id' => bin2hex(random_bytes(16))] + $counts);
        $this->line(vsprintf('Activated: %d, failed: %d, refunded: %d, unresolved: %d', array_values($counts)));

        return self::SUCCESS;
    }
}
