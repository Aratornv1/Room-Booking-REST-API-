<?php

declare(strict_types=1);

use Dotenv\Dotenv;

require __DIR__ . '/../vendor/autoload.php';

// Tests set real variables, so the servers and commands that they start get the same values.
$setDefault = static function (string $name, string $value): void {
    if (getenv($name) === false) {
        putenv($name . '=' . $value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
};

$file = __DIR__ . '/../.env.testing';

if (is_file($file)) {
    foreach (Dotenv::parse((string) file_get_contents($file)) as $name => $value) {
        $setDefault($name, (string) $value);
    }
}

// No test sends anything to a real Sentry project, even if a DSN is set. Laravel reads "null"
// as no value. An empty variable can disappear on Windows, and a .env file could then set it.
foreach (['SENTRY_LARAVEL_DSN', 'SENTRY_DSN', 'SENTRY_SPOTLIGHT'] as $name) {
    putenv($name . '=null');
    $_ENV[$name] = 'null';
    $_SERVER[$name] = 'null';
}

$temporary = sys_get_temp_dir() . '/roombook-phpunit';

$setDefault('APP_ENV', 'testing');
$setDefault('APP_KEY', 'base64:' . base64_encode(random_bytes(32)));
// A configuration cache of another environment must never reach the tests.
$setDefault('APP_CONFIG_CACHE', 'bootstrap/cache/config.testing.php');
$setDefault('CACHE_PATH', $temporary . '/cache');
$setDefault('LOG_PATH', $temporary . '/app.log');
$setDefault('PAYMENT_LEDGER_PATH', $temporary . '/payments.jsonl');
