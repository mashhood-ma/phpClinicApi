<?php

declare(strict_types=1);

final class DoctorController
{
    private DoctorModel $doctors;
    private UserModel $users;
    private ClinicModel $clinics;
    private WorkingHourModel $workingHours;
    private SlotModel $slots;
    private AppointmentModel $appointments;
    private PatientModel $patients;

    public function __construct(private readonly PDO $pdo)
    {
        $this->doctors = new DoctorModel($pdo);
        $this->users = new UserModel($pdo);
        $this->clinics = new ClinicModel($pdo);
        $this->workingHours = new WorkingHourModel($pdo);
        $this->slots = new SlotModel($pdo);
        $this->appointments = new AppointmentModel($pdo);
        $this->patients = new PatientModel($pdo);
    }

    public function index(Request $request): void
    {
        $user = $request->user();
        $isAdmin = $user !== null && $user['role'] === 'admin';
        $includeInactive = $isAdmin && filter_var($request->query('include_inactive', false), FILTER_VALIDATE_BOOLEAN);

        $filters = [
            'clinic_id' => $request->query('clinic_id'),
            'specialty' => $request->query('specialty'),
            'search' => $request->query('search'),
        ];

        $list = $this->doctors->all($filters, $includeInactive);
        if (!$isAdmin) {
            // Do not leak private login contact info in public listing.
            $list = array_map([$this, 'stripPrivateFields'], $list);
        }

        Response::success($list, 'Doctors retrieved.');
    }

    public function show(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $user = $request->user();
        $isAdmin = $user !== null && $user['role'] === 'admin';
        $isOwnerDoctor = $user !== null && $user['role'] === 'doctor' && (int) ($user['doctor']['id'] ?? 0) === $id;

        $doctor = $this->doctors->findById($id, !($isAdmin || $isOwnerDoctor));
        if ($doctor === null) {
            throw new ApiException('پزشک موردنظر یافت نشد.', 404);
        }

        if (!$isAdmin && !$isOwnerDoctor) {
            $doctor = $this->stripPrivateFields($doctor);
        }

        Response::success($doctor, 'Doctor retrieved.');
    }

    public function store(Request $request): void
    {
        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'name' => 'required|string|min:2|max:150',
            'mobile' => 'required|mobile',
            'email' => 'nullable|email|max:150',
            'password' => 'required|string|min:6|max:100',
            'clinic_id' => 'required|integer|min:1',
            'specialty' => 'required|string|min:2|max:150',
            'medical_license_number' => 'required|string|min:3|max:50',
            'profile_image' => 'nullable|string|max:500',
            'biography' => 'nullable|string|max:3000',
            'work_experience' => 'nullable|string|max:3000',
            'is_active' => 'sometimes|boolean',
        ]);

        $mobile = Validator::normalizeMobile((string) $data['mobile']);
        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? strtolower(trim((string) $data['email']))
            : null;
        $license = trim((string) $data['medical_license_number']);
        $clinicId = (int) $data['clinic_id'];

        $isActive = array_key_exists('is_active', $data) ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : true;

        $clinic = $this->clinics->findById($clinicId);
        if ($clinic === null) {
            throw new ApiException('کلینیک موردنظر یافت نشد.', 404);
        }
        if ($isActive && !(bool) $clinic['is_active']) {
            throw new ApiException('کلینیک انتخاب‌شده غیرفعال است. لطفاً یک کلینیک فعال انتخاب کنید.', 422, [
                'clinic_id' => 'امکان ثبت پزشک فعال در کلینیک غیرفعال وجود ندارد.',
            ]);
        }

        if ($isActive && $this->users->mobileExists($mobile)) {
            throw new ApiException('این شماره موبایل قبلاً ثبت شده است.', 409, [
                'mobile' => 'این شماره موبایل قبلاً در سامانه ثبت شده است.',
            ]);
        }

        if ($isActive && $email !== null && $this->users->emailExists($email)) {
            throw new ApiException('این ایمیل قبلاً ثبت شده است.', 409, [
                'email' => 'این ایمیل قبلاً در سامانه ثبت شده است.',
            ]);
        }

        if ($isActive && $this->doctors->licenseExists($license)) {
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
                'is_active' => $isActive,
            ]);

            $doctorId = $this->doctors->create([
                'user_id' => $userId,
                'clinic_id' => $clinicId,
                'specialty' => trim((string) $data['specialty']),
                'medical_license_number' => $license,
                'profile_image' => isset($data['profile_image']) && trim((string) $data['profile_image']) !== '' ? trim((string) $data['profile_image']) : null,
                'biography' => isset($data['biography']) ? trim((string) $data['biography']) : null,
                'work_experience' => isset($data['work_experience']) ? trim((string) $data['work_experience']) : null,
                'is_active' => $isActive,
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        Response::success($this->doctors->findById($doctorId), 'Doctor created successfully.', 201);
    }

    public function update(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $existing = $this->doctors->findById($id);
        if ($existing === null) {
            throw new ApiException('پزشک موردنظر یافت نشد.', 404);
        }

        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'name' => 'sometimes|string|min:2|max:150',
            'mobile' => 'sometimes|mobile',
            'email' => 'sometimes|nullable|email|max:150',
            'password' => 'sometimes|string|min:6|max:100',
            'clinic_id' => 'sometimes|integer|min:1',
            'specialty' => 'sometimes|string|min:2|max:150',
            'medical_license_number' => 'sometimes|string|min:3|max:50',
            'profile_image' => 'sometimes|nullable|string|max:500',
            'biography' => 'sometimes|nullable|string|max:3000',
            'work_experience' => 'sometimes|nullable|string|max:3000',
            'is_active' => 'sometimes|boolean',
        ]);

        $userFields = [];
        $doctorFields = [];
        $targetIsActive = array_key_exists('is_active', $data)
            ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $existing['is_active'];
        $targetMobile = array_key_exists('mobile', $data)
            ? Validator::normalizeMobile((string) $data['mobile'])
            : (string) $existing['mobile'];
        $targetEmail = array_key_exists('email', $data)
            ? ($data['email'] !== null && trim((string) $data['email']) !== '' ? strtolower(trim((string) $data['email'])) : null)
            : $existing['email'];
        $targetLicense = array_key_exists('medical_license_number', $data)
            ? trim((string) $data['medical_license_number'])
            : (string) $existing['medical_license_number'];
        $targetClinicId = array_key_exists('clinic_id', $data)
            ? (int) $data['clinic_id']
            : (int) $existing['clinic_id'];

        if (array_key_exists('name', $data)) {
            $userFields['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('mobile', $data)) {
            $userFields['mobile'] = $targetMobile;
        }
        if (array_key_exists('email', $data)) {
            $userFields['email'] = $targetEmail;
        }
        if (array_key_exists('password', $data)) {
            $userFields['password_hash'] = password_hash((string) $data['password'], PASSWORD_DEFAULT);
        }
        if (array_key_exists('is_active', $data)) {
            $userFields['is_active'] = $targetIsActive;
            $doctorFields['is_active'] = $targetIsActive;
        }
        if (array_key_exists('clinic_id', $data)) {
            $clinic = $this->clinics->findById($targetClinicId);
            if ($clinic === null) {
                throw new ApiException('کلینیک موردنظر یافت نشد.', 404);
            }
            if ($targetIsActive && !(bool) $clinic['is_active']) {
                throw new ApiException('کلینیک انتخاب‌شده غیرفعال است. لطفاً یک کلینیک فعال انتخاب کنید.', 422, [
                    'clinic_id' => 'امکان انتقال پزشک فعال به کلینیک غیرفعال وجود ندارد.',
                ]);
            }
            $doctorFields['clinic_id'] = $targetClinicId;
        }
        if (array_key_exists('specialty', $data)) {
            $doctorFields['specialty'] = trim((string) $data['specialty']);
        }
        if (array_key_exists('medical_license_number', $data)) {
            $doctorFields['medical_license_number'] = $targetLicense;
        }
        if (array_key_exists('profile_image', $data)) {
            $doctorFields['profile_image'] = $data['profile_image'] !== null && trim((string) $data['profile_image']) !== ''
                ? trim((string) $data['profile_image'])
                : null;
        }
        if (array_key_exists('biography', $data)) {
            $doctorFields['biography'] = $data['biography'] !== null ? trim((string) $data['biography']) : null;
        }
        if (array_key_exists('work_experience', $data)) {
            $doctorFields['work_experience'] = $data['work_experience'] !== null ? trim((string) $data['work_experience']) : null;
        }

        if ($targetIsActive && (array_key_exists('mobile', $data) || array_key_exists('is_active', $data))) {
            if ($this->users->mobileExists($targetMobile, $existing['user_id'])) {
                throw new ApiException('این شماره موبایل قبلاً ثبت شده است.', 409, [
                    'mobile' => 'این شماره موبایل قبلاً در سامانه ثبت شده است.',
                ]);
            }
        }
        if ($targetIsActive && $targetEmail !== null && (array_key_exists('email', $data) || array_key_exists('is_active', $data))) {
            if ($this->users->emailExists($targetEmail, $existing['user_id'])) {
                throw new ApiException('این ایمیل قبلاً ثبت شده است.', 409, [
                    'email' => 'این ایمیل قبلاً در سامانه ثبت شده است.',
                ]);
            }
        }
        if ($targetIsActive && (array_key_exists('medical_license_number', $data) || array_key_exists('is_active', $data))) {
            if ($this->doctors->licenseExists($targetLicense, $id)) {
                throw new ApiException('پزشکی با این کد نظام پزشکی قبلاً ثبت شده است.', 409, [
                    'medical_license_number' => 'کد نظام پزشکی باید یکتا باشد.',
                ]);
            }
        }

        $clinicChanged = array_key_exists('clinic_id', $doctorFields)
            && $targetClinicId !== (int) $existing['clinic_id'];

        $this->pdo->beginTransaction();
        try {
            if ($userFields !== []) {
                $this->users->update($existing['user_id'], $userFields);
            }
            if ($doctorFields !== []) {
                $this->doctors->update($id, $doctorFields);
            }
            if ($clinicChanged) {
                $this->workingHours->syncClinicForDoctor($id, $targetClinicId);
                $this->slots->syncClinicForDoctor($id, $targetClinicId);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        Response::success($this->doctors->findById($id), 'Doctor updated successfully.');
    }

    public function updateStatus(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $existing = $this->doctors->findById($id);
        if ($existing === null) {
            throw new ApiException('پزشک موردنظر یافت نشد.', 404);
        }

        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'is_active' => 'required|boolean',
        ]);

        $isActive = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);

        if ($isActive) {
            if ($this->users->mobileExists((string) $existing['mobile'], $existing['user_id'])) {
                throw new ApiException('کاربر فعال دیگری با این شماره موبایل ثبت شده است.', 409, [
                    'mobile' => 'این شماره موبایل قبلاً در سامانه ثبت شده است.',
                ]);
            }
            if ($existing['email'] !== null && $this->users->emailExists((string) $existing['email'], $existing['user_id'])) {
                throw new ApiException('کاربر فعال دیگری با این ایمیل ثبت شده است.', 409, [
                    'email' => 'این ایمیل قبلاً در سامانه ثبت شده است.',
                ]);
            }
            if ($this->doctors->licenseExists((string) $existing['medical_license_number'], $id)) {
                throw new ApiException('پزشک فعال دیگری با این کد نظام پزشکی ثبت شده است.', 409, [
                    'medical_license_number' => 'کد نظام پزشکی باید یکتا باشد.',
                ]);
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->doctors->setActive($id, $isActive);
            $this->users->setActive($existing['user_id'], $isActive);
            if (!$isActive) {
                (new TokenModel($this->pdo))->revokeAllForUser($existing['user_id']);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        Response::success($this->doctors->findById($id), 'Doctor status updated.');
    }

    public function myProfile(Request $request): void
    {
        $user = $request->user();
        $doctorId = (int) ($user['doctor']['id'] ?? 0);
        $doctor = $this->doctors->findById($doctorId);
        if ($doctor === null) {
            throw new ApiException('پروفایل پزشک یافت نشد.', 404);
        }

        $doctor['working_hours'] = $this->workingHours->listByDoctor($doctorId);
        Response::success($doctor, 'Doctor profile retrieved.');
    }

    public function updateMyProfile(Request $request): void
    {
        $user = $request->user();
        $doctorId = (int) ($user['doctor']['id'] ?? 0);
        $existing = $this->doctors->findById($doctorId);
        if ($existing === null) {
            throw new ApiException('پروفایل پزشک یافت نشد.', 404);
        }

        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'name' => 'sometimes|string|min:2|max:150',
            'mobile' => 'sometimes|mobile',
            'email' => 'sometimes|nullable|email|max:150',
            'password' => 'sometimes|string|min:6|max:100',
            'specialty' => 'sometimes|string|min:2|max:150',
            'profile_image' => 'sometimes|nullable|string|max:500',
            'biography' => 'sometimes|nullable|string|max:3000',
            'work_experience' => 'sometimes|nullable|string|max:3000',
        ]);

        $userFields = [];
        $doctorFields = [];

        if (array_key_exists('name', $data)) {
            $userFields['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('mobile', $data)) {
            $mobile = Validator::normalizeMobile((string) $data['mobile']);
            if ($this->users->mobileExists($mobile, $existing['user_id'])) {
                throw new ApiException('این شماره موبایل قبلاً ثبت شده است.', 409, [
                    'mobile' => 'این شماره موبایل قبلاً در سامانه ثبت شده است.',
                ]);
            }
            $userFields['mobile'] = $mobile;
        }
        if (array_key_exists('email', $data)) {
            $email = $data['email'] !== null && trim((string) $data['email']) !== ''
                ? strtolower(trim((string) $data['email']))
                : null;
            if ($email !== null && $this->users->emailExists($email, $existing['user_id'])) {
                throw new ApiException('این ایمیل قبلاً ثبت شده است.', 409, [
                    'email' => 'این ایمیل قبلاً در سامانه ثبت شده است.',
                ]);
            }
            $userFields['email'] = $email;
        }
        if (array_key_exists('password', $data)) {
            $userFields['password_hash'] = password_hash((string) $data['password'], PASSWORD_DEFAULT);
        }
        if (array_key_exists('specialty', $data)) {
            $doctorFields['specialty'] = trim((string) $data['specialty']);
        }
        if (array_key_exists('profile_image', $data)) {
            $doctorFields['profile_image'] = $data['profile_image'] !== null && trim((string) $data['profile_image']) !== ''
                ? trim((string) $data['profile_image'])
                : null;
        }
        if (array_key_exists('biography', $data)) {
            $doctorFields['biography'] = $data['biography'] !== null ? trim((string) $data['biography']) : null;
        }
        if (array_key_exists('work_experience', $data)) {
            $doctorFields['work_experience'] = $data['work_experience'] !== null ? trim((string) $data['work_experience']) : null;
        }

        $this->pdo->beginTransaction();
        try {
            if ($userFields !== []) {
                $this->users->update($existing['user_id'], $userFields);
            }
            if ($doctorFields !== []) {
                $this->doctors->update($doctorId, $doctorFields);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $doctor = $this->doctors->findById($doctorId);
        if ($doctor !== null) {
            $doctor['working_hours'] = $this->workingHours->listByDoctor($doctorId);
        }
        Response::success($doctor, 'Doctor profile updated successfully.');
    }

    public function myWorkingHours(Request $request): void
    {
        $user = $request->user();
        $doctorId = (int) ($user['doctor']['id'] ?? 0);
        Response::success($this->workingHours->listByDoctor($doctorId), 'Working hours retrieved.');
    }

    public function myAppointments(Request $request): void
    {
        $user = $request->user();
        $doctorId = (int) ($user['doctor']['id'] ?? 0);

        $filters = [
            'doctor_id' => $doctorId,
            'status' => $request->query('status'),
            'date' => $request->query('date'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
        ];

        Response::success($this->appointments->list($filters), 'Doctor appointments retrieved.');
    }

    public function myPatients(Request $request): void
    {
        $user = $request->user();
        $doctorId = (int) ($user['doctor']['id'] ?? 0);
        Response::success($this->patients->listByDoctor($doctorId), 'Doctor patients retrieved.');
    }

    private function stripPrivateFields(array $doctor): array
    {
        unset($doctor['mobile'], $doctor['email'], $doctor['user_id']);
        return $doctor;
    }

    private function parseId(string $raw): int
    {
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            throw new ApiException('شناسه پزشک معتبر نیست.', 400);
        }
        return (int) $raw;
    }
}
