<?php

declare(strict_types=1);

namespace Roombook\Services\Payment;

final readonly class ReconciliationReport
{
    public function __construct(
        public int $activated,
        public int $failed,
        public int $refunded,
        public int $unresolved,
    ) {
    }
}
