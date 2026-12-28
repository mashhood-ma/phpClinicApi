<?php

declare(strict_types=1);

final class AuthService
{
    private UserModel $users;
    private PatientModel $patients;
    private DoctorModel $doctors;
    private ClinicModel $clinics;
    private TokenModel $tokens;

    public function __construct(private readonly PDO $pdo)
    {
        $this->users = new UserModel($pdo);
        $this->patients = new PatientModel($pdo);
        $this->doctors = new DoctorModel($pdo);
        $this->clinics = new ClinicModel($pdo);
        $this->tokens = new TokenModel($pdo);
    }

    public function registerPatient(array $data): array
    {
        $validator = new Validator();
        $validator->passes($data, [
            'name' => 'required|string|min:2|max:150',
            'mobile' => 'required|mobile',
            'password' => 'required|string|min:6|max:100',
            'email' => 'nullable|email|max:150',
        ]);

        $mobile = Validator::normalizeMobile((string) $data['mobile']);
        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? strtolower(trim((string) $data['email']))
            : null;

        if ($this->users->mobileExists($mobile)) {
            throw new ApiException('این شماره موبایل قبلاً ثبت شده است.', 409, [
                'mobile' => 'این شماره موبایل قبلاً در سامانه ثبت شده است.',
            ]);
        }

        if ($email !== null && $this->users->emailExists($email)) {
            throw new ApiException('این ایمیل قبلاً ثبت شده است.', 409, [
                'email' => 'این ایمیل قبلاً در سامانه ثبت شده است.',
            ]);
        }

        $this->pdo->beginTransaction();
        try {
            $userId = $this->users->create([
                'name' => trim((string) $data['name']),
                'mobile' => $mobile,
                'email' => $email,
                'password_hash' => password_hash((string) $data['password'], PASSWORD_DEFAULT),
                'role' => 'patient',
                'is_active' => 1,
            ]);

            $this->patients->create($userId);
            $tokenPayload = $this->issueToken($userId, 'patient-register');

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $user = $this->buildUserProfile($userId);

        return [
            'user' => $user,
            'token' => $tokenPayload['token'],
            'token_type' => 'Bearer',
            'expires_at' => $tokenPayload['expires_at'],
        ];
    }

    public function registerDoctor(array $data): array
    {
        $validator = new Validator();
        $validator->passes($data, [
            'name' => 'required|string|min:2|max:150',
            'mobile' => 'required|mobile',
            'password' => 'required|string|min:6|max:100',
            'email' => 'nullable|email|max:150',
            'clinic_id' => 'required|integer|min:1',
            'specialty' => 'required|string|min:2|max:150',
            'medical_license_number' => 'required|string|min:3|max:50',
            'profile_image' => 'nullable|string|max:500',
            'biography' => 'nullable|string|max:3000',
            'work_experience' => 'nullable|string|max:3000',
        ]);

        $mobile = Validator::normalizeMobile((string) $data['mobile']);
        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? strtolower(trim((string) $data['email']))
            : null;
        $license = trim((string) $data['medical_license_number']);
        $clinicId = (int) $data['clinic_id'];

        $clinic = $this->clinics->findById($clinicId);
        if ($clinic === null) {
            throw new ApiException('کلینیک موردنظر یافت نشد.', 404);
        }
        if (!(bool) $clinic['is_active']) {
            throw new ApiException('کلینیک انتخاب‌شده غیرفعال است. لطفاً یک کلینیک فعال انتخاب کنید.', 422, [
                'clinic_id' => 'امکان ثبت‌نام پزشک در کلینیک غیرفعال وجود ندارد.',
            ]);
        }

        if ($this->users->mobileExists($mobile)) {
            throw new ApiException('این شماره موبایل قبلاً ثبت شده است.', 409, [
                'mobile' => 'این شماره موبایل قبلاً در سامانه ثبت شده است.',
            ]);
        }

        if ($email !== null && $this->users->emailExists($email)) {
            throw new ApiException('این ایمیل قبلاً ثبت شده است.', 409, [
                'email' => 'این ایمیل قبلاً در سامانه ثبت شده است.',
            ]);
        }

        if ($this->doctors->licenseExists($license)) {
            throw new ApiException('پزشکی با این کد نظام پزشکی قبلاً ثبت شده است.', 409, [
                'medical_license_number' => 'کد نظام پزشکی باید یکتا باشد.',
            ]);
        }

        $this->pdo->beginTransaction();
        try {
            $userId = $this->users->create([
                'name' => trim((string) $data['name']),
                'mobile' => $mobile,
                'email' => $email,
                'password_hash' => password_hash((string) $data['password'], PASSWORD_DEFAULT),
                'role' => 'doctor',
                'is_active' => 1,
            ]);

            $this->doctors->create([
                'user_id' => $userId,
                'clinic_id' => $clinicId,
                'specialty' => trim((string) $data['specialty']),
                'medical_license_number' => $license,
                'profile_image' => isset($data['profile_image']) && trim((string) $data['profile_image']) !== '' ? trim((string) $data['profile_image']) : null,
                'biography' => isset($data['biography']) ? trim((string) $data['biography']) : null,
                'work_experience' => isset($data['work_experience']) ? trim((string) $data['work_experience']) : null,
                'is_active' => 1,
            ]);

            $tokenPayload = $this->issueToken($userId, 'doctor-register');
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $user = $this->buildUserProfile($userId);

        return [
            'user' => $user,
            'token' => $tokenPayload['token'],
            'token_type' => 'Bearer',
            'expires_at' => $tokenPayload['expires_at'],
        ];
    }

    public function login(array $data): array
    {
        $validator = new Validator();
        $validator->passes($data, [
            'password' => 'required|string',
            'mobile' => 'sometimes|string',
            'email' => 'sometimes|string',
            'identifier' => 'sometimes|string',
        ]);

        $identifier = trim((string) ($data['identifier'] ?? $data['mobile'] ?? $data['email'] ?? ''));
        if ($identifier === '') {
            throw new ApiException('شماره موبایل یا ایمیل الزامی است.', 422, [
                'mobile' => 'لطفاً شماره موبایل یا ایمیل خود را وارد کنید.',
            ]);
        }

        if (str_contains($identifier, '@')) {
            $userRow = $this->users->findByEmailWithPassword(strtolower($identifier));
        } else {
            $normalizedMobile = Validator::normalizeMobile($identifier);
            $userRow = $this->users->findByMobileWithPassword($normalizedMobile);
        }

        if ($userRow === null || !password_verify((string) $data['password'], (string) $userRow['password_hash'])) {
            throw new ApiException('شماره موبایل/ایمیل یا رمز عبور اشتباه است.', 401);
        }

        if (!(bool) $userRow['is_active']) {
            throw new ApiException('این حساب کاربری غیرفعال شده است.', 403);
        }

        // If doctor, ensure their doctor profile is also active.
        if ($userRow['role'] === 'doctor') {
            $doctor = $this->doctors->findByUserId((int) $userRow['id']);
            if ($doctor === null || !$doctor['is_active']) {
                throw new ApiException('حساب کاربری این پزشک غیرفعال شده است.', 403);
            }
        }

        $tokenName = isset($data['device_name']) && is_string($data['device_name'])
            ? mb_substr(trim($data['device_name']), 0, 100)
            : 'api-login';

        $tokenPayload = $this->issueToken((int) $userRow['id'], $tokenName);
        $user = $this->buildUserProfile((int) $userRow['id']);

        return [
            'user' => $user,
            'token' => $tokenPayload['token'],
            'token_type' => 'Bearer',
            'expires_at' => $tokenPayload['expires_at'],
        ];
    }

    public function logout(int $tokenId): void
    {
        $this->tokens->revokeById($tokenId);
    }

    /**
     * @return array{user: array<string, mixed>, token_id: int}|null
     */
    public function authenticateToken(string $plainToken): ?array
    {
        $tokenHash = hash('sha256', $plainToken);
        $row = $this->tokens->findValidByHash($tokenHash);
        if ($row === null || !(bool) $row['is_active']) {
            return null;
        }

        $userId = (int) $row['user_id'];
        $tokenId = (int) $row['token_id'];

        $user = $this->buildUserProfile($userId);
        if ($user === null) {
            return null;
        }

        // Deactivated doctors cannot use existing tokens.
        if ($user['role'] === 'doctor' && isset($user['doctor']) && !$user['doctor']['is_active']) {
            return null;
        }

        $this->tokens->touchLastUsed($tokenId);

        return [
            'user' => $user,
            'token_id' => $tokenId,
        ];
    }

    public function buildUserProfile(int $userId): ?array
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            return null;
        }

        $profile = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'mobile' => $user['mobile'],
            'email' => $user['email'],
            'role' => $user['role'],
            'is_active' => (bool) $user['is_active'],
            'created_at' => $user['created_at'],
        ];

        if ($user['role'] === 'doctor') {
            $profile['doctor'] = $this->doctors->findByUserId((int) $user['id']);
        } elseif ($user['role'] === 'patient') {
            $profile['patient'] = $this->patients->findByUserId((int) $user['id']);
        }

        return $profile;
    }

    /**
     * @return array{token: string, expires_at: string|null}
     */
    private function issueToken(int $userId, string $tokenName): array
    {
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);

        $ttlMinutes = (int) env('TOKEN_TTL_MINUTES', 10080);
        $expiresAt = $ttlMinutes > 0
            ? (new DateTimeImmutable('now'))->modify("+{$ttlMinutes} minutes")->format('Y-m-d H:i:s')
            : null;

        $this->tokens->create($userId, $tokenHash, $tokenName, $expiresAt);

        return [
            'token' => $plainToken,
            'expires_at' => $expiresAt,
        ];
    }
}
