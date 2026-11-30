<?php

declare(strict_types=1);

use Roombook\Factory\ApplicationFactory;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Infrastructure\Config\Env;

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
ini_set('default_mimetype', '');
header_remove('X-Powered-By');
error_reporting(E_ALL);
ob_start();

// A fatal error cannot be caught, so the error response is sent on shutdown.
register_shutdown_function(static function (): void {
    $error = error_get_last();
    $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;

    if ($error === null || ($error['type'] & $fatal) === 0 || headers_sent()) {
        return;
    }

    if (ob_get_level() > 0) {
        ob_clean();
    }

    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":{"code":"internal_error","message":"An unexpected error occurred.","details":{}}}';
});

// Warnings and notices become exceptions, except those silenced with "@".
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    require __DIR__ . '/../vendor/autoload.php';

    ApplicationFactory::create(Env::load(__DIR__ . '/../.env'))->handle(Request::fromGlobals())->send();
} catch (Throwable $exception) {
    // Reached only when the application cannot be built or the response cannot be sent.
    error_log($exception::class . ' in ' . $exception->getFile() . ':' . $exception->getLine());

    if (class_exists(Response::class)) {
        Response::error(500, 'internal_error', 'An unexpected error occurred.')->send();
    } else {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo '{"error":{"code":"internal_error","message":"An unexpected error occurred.","details":{}}}';
    }
}
