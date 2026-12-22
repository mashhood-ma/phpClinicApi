<?php

declare(strict_types=1);

$frontendOriginsRaw = (string) env('FRONTEND_URL', 'http://localhost:3000');
$frontendOrigins = array_values(array_filter(array_map('trim', explode(',', $frontendOriginsRaw))));

return [
    'name' => (string) env('APP_NAME', 'Medical Appointment API'),
    'env' => (string) env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'timezone' => (string) env('APP_TIMEZONE', 'Asia/Tehran'),
    'url' => rtrim((string) env('APP_URL', 'http://localhost:8000'), '/'),
    'allowed_origins' => $frontendOrigins,
    'token_ttl_minutes' => (int) env('TOKEN_TTL_MINUTES', 10080),
];
