<?php

declare(strict_types=1);

return [
    // The time zone of the calendar days in the availability and on the schedule page.
    'timezone' => env('ROOMBOOK_TIMEZONE') ?: 'UTC',

    // IP addresses of your reverse proxies, separated by commas.
    'trusted_proxies' => env('TRUSTED_PROXIES') ?: '',

    // Records of the simulated payment provider. A relative path starts at the project root.
    'payment_ledger_path' => env('PAYMENT_LEDGER_PATH') ?: 'storage/app/private/payments/ledger.jsonl',
];
