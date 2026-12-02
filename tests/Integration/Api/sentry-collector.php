<?php

declare(strict_types=1);

// Takes the place of Sentry in the tests: it writes down everything that it receives.
$body = (string) file_get_contents('php://input');

if (($_SERVER['HTTP_CONTENT_ENCODING'] ?? '') === 'gzip') {
    $body = (string) gzdecode($body);
}

$headers = $_SERVER['HTTP_X_SENTRY_AUTH'] ?? '';
$headers = is_string($headers) ? $headers : '';
file_put_contents((string) getenv('SENTRY_COLLECTOR_FILE'), $headers . "\n" . $body . "\n", FILE_APPEND | LOCK_EX);

header('Content-Type: application/json');
echo '{}';
