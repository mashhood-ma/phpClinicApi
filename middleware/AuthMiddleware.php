<?php

declare(strict_types=1);

final class AuthMiddleware
{
    public static function requireAuth(PDO $pdo): callable
    {
        return static function (Request $request) use ($pdo): void {
            $plainToken = $request->bearerToken();
            if ($plainToken === null || $plainToken === '') {
                throw new ApiException('Authentication required.', 401);
            }

            $authService = new AuthService($pdo);
            $result = $authService->authenticateToken($plainToken);

            if ($result === null) {
                throw new ApiException('Invalid or expired token.', 401);
            }

            $request->setUser($result['user'], $result['token_id']);
        };
    }

    public static function optionalAuth(PDO $pdo): callable
    {
        return static function (Request $request) use ($pdo): void {
            $plainToken = $request->bearerToken();
            if ($plainToken === null || $plainToken === '') {
                return;
            }

            $authService = new AuthService($pdo);
            $result = $authService->authenticateToken($plainToken);

            if ($result !== null) {
                $request->setUser($result['user'], $result['token_id']);
            }
        };
    }
}
