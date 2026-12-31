<?php

declare(strict_types=1);

final class AuthController
{
    private AuthService $authService;

    public function __construct(PDO $pdo)
    {
        $this->authService = new AuthService($pdo);
    }

    public function register(Request $request): void
    {
        $result = $this->authService->registerPatient($request->all());
        Response::success($result, 'Patient registered successfully.', 201);
    }

    public function registerDoctor(Request $request): void
    {
        $result = $this->authService->registerDoctor($request->all());
        Response::success($result, 'Doctor registered successfully.', 201);
    }

    public function login(Request $request): void
    {
        $result = $this->authService->login($request->all());
        Response::success($result, 'Login successful.');
    }

    public function logout(Request $request): void
    {
        $tokenId = $request->tokenId();
        if ($tokenId !== null) {
            $this->authService->logout($tokenId);
        }
        Response::success(null, 'Logged out successfully.');
    }

    public function me(Request $request): void
    {
        Response::success($request->user(), 'Authenticated user retrieved.');
    }

    public function updateMe(Request $request): void
    {
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
        }

        $updated = $this->authService->updateProfile((int) $user['id'], $request->all());
        Response::success($updated, 'Profile updated successfully.');
    }

    public function changePassword(Request $request): void
    {
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
        }

        $this->authService->changePassword((int) $user['id'], $request->tokenId(), $request->all());
        Response::success(null, 'Password changed successfully.');
    }
}
