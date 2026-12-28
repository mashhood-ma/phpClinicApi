<?php

declare(strict_types=1);

final class ClinicController
{
    private ClinicModel $clinics;
    private DoctorModel $doctors;

    public function __construct(PDO $pdo)
    {
        $this->clinics = new ClinicModel($pdo);
        $this->doctors = new DoctorModel($pdo);
    }

    public function index(Request $request): void
    {
        $user = $request->user();
        $isAdmin = $user !== null && $user['role'] === 'admin';
        $includeInactive = $isAdmin && filter_var($request->query('include_inactive', false), FILTER_VALIDATE_BOOLEAN);
        $search = $request->query('search');

        $list = $this->clinics->all($includeInactive, is_string($search) ? $search : null);
        $formatted = array_map([$this, 'formatClinic'], $list);
        Response::success($formatted, 'Clinics retrieved.');
    }

    public function show(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $clinic = $this->clinics->findById($id);

        $user = $request->user();
        $isAdmin = $user !== null && $user['role'] === 'admin';

        if ($clinic === null || (!$isAdmin && !(bool) $clinic['is_active'])) {
            throw new ApiException('کلینیک موردنظر یافت نشد.', 404);
        }

        $result = $this->formatClinic($clinic);
        $result['doctors'] = $this->doctors->all(['clinic_id' => $id], false);
        Response::success($result, 'Clinic retrieved.');
    }

    public function store(Request $request): void
    {
        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'name' => 'required|string|min:2|max:150',
            'address' => 'required|string|min:5|max:500',
            'phone' => 'nullable|string|max:30',
            'is_active' => 'sometimes|boolean',
        ]);

        $name = trim((string) $data['name']);
        $isActive = array_key_exists('is_active', $data) ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : true;
        if ($isActive && $this->clinics->nameExists($name)) {
            throw new ApiException('کلینیکی با این نام قبلاً ثبت شده است.', 409, [
                'name' => 'نام کلینیک تکراری است.',
            ]);
        }

        $id = $this->clinics->create([
            'name' => $name,
            'address' => trim((string) $data['address']),
            'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
            'is_active' => $isActive,
        ]);

        $clinic = $this->clinics->findById($id);
        Response::success($clinic !== null ? $this->formatClinic($clinic) : null, 'Clinic created successfully.', 201);
    }

    public function update(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $existing = $this->clinics->findById($id);
        if ($existing === null) {
            throw new ApiException('کلینیک موردنظر یافت نشد.', 404);
        }

        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'name' => 'sometimes|string|min:2|max:150',
            'address' => 'sometimes|string|min:5|max:500',
            'phone' => 'sometimes|nullable|string|max:30',
            'is_active' => 'sometimes|boolean',
        ]);

        $fields = [];
        $targetName = array_key_exists('name', $data) ? trim((string) $data['name']) : (string) $existing['name'];
        $targetIsActive = array_key_exists('is_active', $data)
            ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $existing['is_active'];

        if (array_key_exists('name', $data)) {
            $fields['name'] = $targetName;
        }
        if (array_key_exists('address', $data)) {
            $fields['address'] = trim((string) $data['address']);
        }
        if (array_key_exists('phone', $data)) {
            $fields['phone'] = $data['phone'] !== null && trim((string) $data['phone']) !== ''
                ? trim((string) $data['phone'])
                : null;
        }
        if (array_key_exists('is_active', $data)) {
            $fields['is_active'] = $targetIsActive;
        }

        if ($targetIsActive && (array_key_exists('name', $data) || array_key_exists('is_active', $data))) {
            if ($this->clinics->nameExists($targetName, $id)) {
                throw new ApiException('کلینیکی با این نام قبلاً ثبت شده است.', 409, [
                    'name' => 'نام کلینیک تکراری است.',
                ]);
            }
        }

        $this->clinics->update($id, $fields);
        $clinic = $this->clinics->findById($id);
        Response::success($clinic !== null ? $this->formatClinic($clinic) : null, 'Clinic updated successfully.');
    }

    public function updateStatus(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $existing = $this->clinics->findById($id);
        if ($existing === null) {
            throw new ApiException('کلینیک موردنظر یافت نشد.', 404);
        }

        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'is_active' => 'required|boolean',
        ]);

        $isActive = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);
        if ($isActive && $this->clinics->nameExists((string) $existing['name'], $id)) {
            throw new ApiException('کلینیک فعال دیگری با این نام ثبت شده است.', 409, [
                'name' => 'نام کلینیک تکراری است.',
            ]);
        }
        $this->clinics->setActive($id, $isActive);

        $clinic = $this->clinics->findById($id);
        Response::success($clinic !== null ? $this->formatClinic($clinic) : null, 'Clinic status updated.');
    }

    private function formatClinic(array $row): array
    {
        $formatted = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'address' => $row['address'],
            'phone' => $row['phone'],
            'is_active' => (bool) $row['is_active'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
        if (array_key_exists('active_doctors_count', $row)) {
            $formatted['active_doctors_count'] = (int) $row['active_doctors_count'];
        }
        return $formatted;
    }

    private function parseId(string $raw): int
    {
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            throw new ApiException('شناسه کلینیک معتبر نیست.', 400);
        }
        return (int) $raw;
    }
}
