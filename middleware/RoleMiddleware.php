<?php

declare(strict_types=1);

final class RoleMiddleware
{
    public static function allow(string ...$roles): callable
    {
        return static function (Request $request) use ($roles): void {
            $user = $request->user();
            if ($user === null) {
                throw new ApiException('Authentication required.', 401);
            }

            if (!in_array((string) ($user['role'] ?? ''), $roles, true)) {
                throw new ApiException('You do not have permission to perform this action.', 403);
            }
        };
    }
}
