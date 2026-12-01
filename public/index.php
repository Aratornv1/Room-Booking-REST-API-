<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

// Stack traces must never contain arguments such as passwords or payment tokens.
ini_set('zend.exception_ignore_args', '1');
header_remove('X-Powered-By');

require __DIR__ . '/../vendor/autoload.php';

/** @var Application $app */
$app = require __DIR__ . '/../bootstrap/app.php';

$app->handleRequest(Request::capture());
