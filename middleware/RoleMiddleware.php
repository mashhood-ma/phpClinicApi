<?php

declare(strict_types=1);

final class RoleMiddleware
{
    public static function allow(string ...$roles): callable
    {
        return static function (Request $request) use ($roles): void {
            $user = $request->user();
            if ($user === null) {
                throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
            }

            if (!in_array((string) ($user['role'] ?? ''), $roles, true)) {
                throw new ApiException('شما مجوز دسترسی به این بخش را ندارید.', 403);
            }
        };
    }
}
