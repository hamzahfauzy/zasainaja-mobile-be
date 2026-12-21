<?php

declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

use App\Core\{Request, Response};

$app = require dirname(__DIR__) . '/config/app.php';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, $app['origins'], true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
}
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
if (Request::method() === 'OPTIONS') {
    http_response_code(204);
    exit;
}
set_exception_handler(function (Throwable $e) use ($app) {
    error_log((string)$e);
    Response::error($app['debug'] ? $e->getMessage() : 'Terjadi kesalahan internal server.', 500);
});
try {
    $router = require dirname(__DIR__) . '/routes/api.php';
    $router->dispatch();
} catch (Throwable $e) {
    error_log((string)$e);
    Response::error($app['debug'] ? $e->getMessage() : 'Terjadi kesalahan internal server.', 500);
}
