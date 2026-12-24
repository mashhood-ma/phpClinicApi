<?php

declare(strict_types=1);

final class AuthMiddleware
{
    public static function requireAuth(PDO $pdo): callable
    {
        return static function (Request $request) use ($pdo): void {
            $plainToken = $request->bearerToken();
            if ($plainToken === null || $plainToken === '') {
                throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
            }

            $authService = new AuthService($pdo);
            $result = $authService->authenticateToken($plainToken);

            if ($result === null) {
                throw new ApiException('توکن احراز هویت نامعتبر یا منقضی شده است. لطفاً دوباره وارد شوید.', 401);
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
