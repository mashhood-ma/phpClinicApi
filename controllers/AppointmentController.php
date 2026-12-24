<?php

declare(strict_types=1);

final class AppointmentController
{
    private AppointmentModel $appointments;
    private AppointmentService $service;

    public function __construct(PDO $pdo)
    {
        $this->appointments = new AppointmentModel($pdo);
        $this->service = new AppointmentService($pdo);
    }

    public function index(Request $request): void
    {
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
        }

        $filters = [
            'status' => $request->query('status'),
            'date' => $request->query('date'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
        ];

        if ($user['role'] === 'patient') {
            $filters['patient_id'] = (int) ($user['patient']['id'] ?? 0);
        } elseif ($user['role'] === 'doctor') {
            $filters['doctor_id'] = (int) ($user['doctor']['id'] ?? 0);
        } elseif ($user['role'] === 'admin') {
            if ($request->query('doctor_id') !== null) {
                $filters['doctor_id'] = (int) $request->query('doctor_id');
            }
            if ($request->query('patient_id') !== null) {
                $filters['patient_id'] = (int) $request->query('patient_id');
            }
            if ($request->query('clinic_id') !== null) {
                $filters['clinic_id'] = (int) $request->query('clinic_id');
            }
        }

        Response::success($this->appointments->list($filters), 'Appointments retrieved.');
    }

    public function show(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $appointment = $this->appointments->findById($id);
        if ($appointment === null) {
            throw new ApiException('نوبت موردنظر یافت نشد.', 404);
        }

        $user = $request->user();
        if ($user === null) {
            throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
        }

        if ($user['role'] === 'patient' && $appointment['patient_id'] !== (int) ($user['patient']['id'] ?? 0)) {
            throw new ApiException('شما مجوز مشاهده این نوبت را ندارید.', 403);
        }
        if ($user['role'] === 'doctor' && $appointment['doctor_id'] !== (int) ($user['doctor']['id'] ?? 0)) {
            throw new ApiException('شما مجوز مشاهده این نوبت را ندارید.', 403);
        }

        Response::success($appointment, 'Appointment retrieved.');
    }

    public function store(Request $request): void
    {
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
        }

        $appointment = $this->service->bookAppointment($user, $request->all());
        Response::success($appointment, 'Appointment booked successfully.', 201);
    }

    public function cancel(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
        }

        $reason = $request->input('reason');
        $appointment = $this->service->cancelAppointment(
            $id,
            $user,
            is_string($reason) ? trim($reason) : null
        );

        Response::success($appointment, 'Appointment cancelled successfully.');
    }

    public function updateStatus(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '');
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
        }

        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'status' => 'required|in:Pending,Confirmed,Cancelled,Completed',
            'reason' => 'sometimes|nullable|string|max:255',
        ]);

        $appointment = $this->service->updateStatus(
            $id,
            (string) $data['status'],
            $user,
            isset($data['reason']) ? trim((string) $data['reason']) : null
        );

        Response::success($appointment, 'Appointment status updated.');
    }

    private function parseId(string $raw): int
    {
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            throw new ApiException('شناسه نوبت معتبر نیست.', 400);
        }
        return (int) $raw;
    }
}
