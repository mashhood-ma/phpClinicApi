<?php

declare(strict_types=1);

final class DoctorController
{
    private DoctorModel $doctors;
    private UserModel $users;
    private ClinicModel $clinics;
    private WorkingHourModel $workingHours;
    private AppointmentModel $appointments;
    private PatientModel $patients;

    public function __construct(private readonly PDO $pdo)
    {
        $this->doctors = new DoctorModel($pdo);
        $this->users = new UserModel($pdo);
        $this->clinics = new ClinicModel($pdo);
        $this->workingHours = new WorkingHourModel($pdo);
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
            throw new ApiException('Doctor not found.', 404);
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

        $clinic = $this->clinics->findById($clinicId);
        if ($clinic === null) {
            throw new ApiException('Clinic not found.', 404);
        }

        if ($this->users->mobileExists($mobile)) {
            throw new ApiException('This mobile number is already registered.', 409, [
                'mobile' => 'The mobile number has already been taken.',
            ]);
        }

        if ($email !== null && $this->users->emailExists($email)) {
            throw new ApiException('This email address is already registered.', 409, [
                'email' => 'The email has already been taken.',
            ]);
        }

        if ($this->doctors->licenseExists($license)) {
            throw new ApiException('A doctor with this medical license number already exists.', 409, [
                'medical_license_number' => 'The medical license number must be unique.',
            ]);
        }

        $isActive = array_key_exists('is_active', $data) ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : true;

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
            throw new ApiException('Doctor not found.', 404);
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

        if (array_key_exists('name', $data)) {
            $userFields['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('mobile', $data)) {
            $mobile = Validator::normalizeMobile((string) $data['mobile']);
            if ($this->users->mobileExists($mobile, $existing['user_id'])) {
                throw new ApiException('This mobile number is already registered.', 409, [
                    'mobile' => 'The mobile number has already been taken.',
                ]);
            }
            $userFields['mobile'] = $mobile;
        }
        if (array_key_exists('email', $data)) {
            $email = $data['email'] !== null && trim((string) $data['email']) !== ''
                ? strtolower(trim((string) $data['email']))
                : null;
            if ($email !== null && $this->users->emailExists($email, $existing['user_id'])) {
                throw new ApiException('This email address is already registered.', 409, [
                    'email' => 'The email has already been taken.',
                ]);
            }
            $userFields['email'] = $email;
        }
        if (array_key_exists('password', $data)) {
            $userFields['password_hash'] = password_hash((string) $data['password'], PASSWORD_DEFAULT);
        }
        if (array_key_exists('is_active', $data)) {
            $active = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);
            $userFields['is_active'] = $active;
            $doctorFields['is_active'] = $active;
        }
        if (array_key_exists('clinic_id', $data)) {
            $clinicId = (int) $data['clinic_id'];
            if ($this->clinics->findById($clinicId) === null) {
                throw new ApiException('Clinic not found.', 404);
            }
            $doctorFields['clinic_id'] = $clinicId;
        }
        if (array_key_exists('specialty', $data)) {
            $doctorFields['specialty'] = trim((string) $data['specialty']);
        }
        if (array_key_exists('medical_license_number', $data)) {
            $license = trim((string) $data['medical_license_number']);
            if ($this->doctors->licenseExists($license, $id)) {
                throw new ApiException('A doctor with this medical license number already exists.', 409, [
                    'medical_license_number' => 'The medical license number must be unique.',
                ]);
            }
            $doctorFields['medical_license_number'] = $license;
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
                $this->doctors->update($id, $doctorFields);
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
            throw new ApiException('Doctor not found.', 404);
        }

        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'is_active' => 'required|boolean',
        ]);

        $isActive = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);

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
            throw new ApiException('Doctor profile not found.', 404);
        }

        $doctor['working_hours'] = $this->workingHours->listByDoctor($doctorId);
        Response::success($doctor, 'Doctor profile retrieved.');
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
            throw new ApiException('Invalid doctor ID.', 400);
        }
        return (int) $raw;
    }
}
