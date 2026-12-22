<?php

declare(strict_types=1);

final class CorsMiddleware
{
    /**
     * @param array<int, string> $allowedOrigins
     */
    public static function handle(Request $request, array $allowedOrigins): void
    {
        $origin = $request->header('origin');

        if ($origin !== null && $origin !== '') {
            $normalizedOrigin = rtrim($origin, '/');
            $normalizedAllowed = array_map(static fn (string $o): string => rtrim($o, '/'), $allowedOrigins);

            if (in_array('*', $normalizedAllowed, true)) {
                header('Access-Control-Allow-Origin: *');
            } elseif (in_array($normalizedOrigin, $normalizedAllowed, true)) {
                header("Access-Control-Allow-Origin: {$normalizedOrigin}");
                header('Access-Control-Allow-Credentials: true');
                header('Vary: Origin');
            }
        }

        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, Accept, X-Requested-With');
        header('Access-Control-Max-Age: 86400');

        if ($request->method() === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }
}
