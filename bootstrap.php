<?php

declare(strict_types=1);
$envFile = __DIR__ . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $v = trim($v);
        if (strlen($v) > 1 && (($v[0] === '"' && str_ends_with($v, '"')) || ($v[0] === "'" && str_ends_with($v, "'")))) $v = substr($v, 1, -1);
        if (getenv(trim($k)) === false) putenv(trim($k) . '=' . $v);
    }
}
require __DIR__ . '/src/Core/Database.php';
require __DIR__ . '/src/Core/Response.php';
require __DIR__ . '/src/Core/Request.php';
require __DIR__ . '/src/Core/Router.php';
require __DIR__ . '/src/Core/Auth.php';
require __DIR__ . '/src/Core/Upload.php';
require __DIR__ . '/src/Core/FirebaseMessaging.php';
require __DIR__ . '/src/Core/Logger.php';
require __DIR__ . '/src/Core/GoogleToken.php';
require __DIR__ . '/src/Services/GoogleAuthService.php';
require __DIR__ . '/src/Controllers/ApiController.php';
require __DIR__ . '/src/Controllers/AuthController.php';
require __DIR__ . '/src/Controllers/DeviceTokenController.php';
require __DIR__ . '/src/Controllers/PartnerController.php';
require __DIR__ . '/src/Controllers/CustomerController.php';
require __DIR__ . '/src/Controllers/ServiceController.php';
require __DIR__ . '/src/Controllers/PortfolioController.php';
require __DIR__ . '/src/Controllers/ConversationController.php';
require __DIR__ . '/src/Controllers/TaskController.php';
require __DIR__ . '/src/Controllers/ReviewController.php';
require __DIR__ . '/src/Controllers/NotificationController.php';
date_default_timezone_set((require __DIR__ . '/config/app.php')['timezone']);
