<?php

declare(strict_types=1);

$baseDir = dirname(__DIR__);

// Load environment configuration
require_once $baseDir . '/config/env.php';
loadEnv($baseDir . '/.env');

$appConfig = require $baseDir . '/config/app.php';
date_default_timezone_set($appConfig['timezone']);

// Error handling setup
error_reporting(E_ALL);
ini_set('display_errors', '0');

// Simple class autoloader for project directories
spl_autoload_register(static function (string $className) use ($baseDir): void {
    $directories = [
        '/config/',
        '/helpers/',
        '/middleware/',
        '/models/',
        '/services/',
        '/controllers/',
    ];

    foreach ($directories as $dir) {
        $file = $baseDir . $dir . $className . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

// Require Database explicitly since it lives in config/database.php (lowercase filename)
require_once $baseDir . '/config/database.php';

try {
    $request = new Request();

    // Handle CORS & preflight OPTIONS requests before anything else
    CorsMiddleware::handle($request, $appConfig['allowed_origins']);

    $pdo = Database::getConnection();
    $router = new Router();

    $registerRoutes = require $baseDir . '/routes/api.php';
    $registerRoutes($router, $pdo);

    $router->dispatch($request);
} catch (ApiException $e) {
    Response::error($e->getMessage(), $e->getStatusCode(), $e->getErrors());
} catch (PDOException $e) {
    Logger::error('Database error: ' . $e->getMessage(), [
        'code' => $e->getCode(),
        'path' => $_SERVER['REQUEST_URI'] ?? '',
    ]);

    if ($appConfig['debug']) {
        Response::error('خطایی در ارتباط با پایگاه داده رخ داد.', 500, ['detail' => $e->getMessage()]);
    }
    Response::error('خطای داخلی پایگاه داده رخ داد. لطفاً بعداً دوباره تلاش کنید.', 500);
} catch (Throwable $e) {
    Logger::error('Unhandled exception: ' . $e->getMessage(), [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'path' => $_SERVER['REQUEST_URI'] ?? '',
    ]);

    if ($appConfig['debug']) {
        Response::error('خطای داخلی سرور رخ داد.', 500, ['detail' => $e->getMessage()]);
    }
    Response::error('خطای داخلی سرور رخ داد. لطفاً بعداً دوباره تلاش کنید.', 500);
}
