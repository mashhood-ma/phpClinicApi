<?php

declare(strict_types=1);

final class ScheduleController
{
    private ScheduleService $scheduleService;
    private WorkingHourModel $workingHours;
    private SlotModel $slots;
    private DoctorModel $doctors;

    public function __construct(PDO $pdo)
    {
        $this->scheduleService = new ScheduleService($pdo);
        $this->workingHours = new WorkingHourModel($pdo);
        $this->slots = new SlotModel($pdo);
        $this->doctors = new DoctorModel($pdo);
    }

    public function listWorkingHours(Request $request, array $params): void
    {
        $doctorId = $this->parseId($params['id'] ?? '', 'doctor');
        $this->ensureAdminOrOwningDoctor($request, $doctorId);

        if ($this->doctors->findById($doctorId) === null) {
            throw new ApiException('پزشک موردنظر یافت نشد.', 404);
        }

        Response::success($this->workingHours->listByDoctor($doctorId), 'Working hours retrieved.');
    }

    public function storeWorkingHour(Request $request, array $params): void
    {
        $doctorId = $this->parseId($params['id'] ?? '', 'doctor');
        $this->ensureAdminOrOwningDoctor($request, $doctorId);
        $wh = $this->scheduleService->createWorkingHour($doctorId, $request->all());
        Response::success($wh, 'Working hour created successfully.', 201);
    }

    public function updateWorkingHour(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '', 'working hour');
        $existing = $this->workingHours->findById($id);
        if ($existing === null) {
            throw new ApiException('ساعت کاری موردنظر یافت نشد.', 404);
        }
        $this->ensureAdminOrOwningDoctor($request, (int) $existing['doctor_id']);
        $wh = $this->scheduleService->updateWorkingHour($id, $request->all());
        Response::success($wh, 'Working hour updated successfully.');
    }

    public function toggleWorkingHourStatus(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '', 'working hour');
        $existing = $this->workingHours->findById($id);
        if ($existing === null) {
            throw new ApiException('ساعت کاری موردنظر یافت نشد.', 404);
        }
        $this->ensureAdminOrOwningDoctor($request, (int) $existing['doctor_id']);
        $data = $request->all();
        $validator = new Validator();
        $validator->passes($data, [
            'is_active' => 'required|boolean',
        ]);

        $wh = $this->scheduleService->updateWorkingHour($id, [
            'is_active' => filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN),
        ]);
        Response::success($wh, 'Working hour status updated.');
    }

    public function deleteWorkingHour(Request $request, array $params): void
    {
        $id = $this->parseId($params['id'] ?? '', 'working hour');
        $existing = $this->workingHours->findById($id);
        if ($existing === null) {
            throw new ApiException('ساعت کاری موردنظر یافت نشد.', 404);
        }
        $this->ensureAdminOrOwningDoctor($request, (int) $existing['doctor_id']);
        $this->workingHours->delete($id);
        Response::success(null, 'Working hour deleted successfully.');
    }

    public function generateSlots(Request $request, array $params): void
    {
        $doctorId = $this->parseId($params['id'] ?? '', 'doctor');
        $this->ensureAdminOrOwningDoctor($request, $doctorId);
        $result = $this->scheduleService->generateSlots($doctorId, $request->all());
        Response::success($result, 'Appointment slots generated successfully.', 201);
    }

    public function listAllSlots(Request $request, array $params): void
    {
        $doctorId = $this->parseId($params['id'] ?? '', 'doctor');
        $this->ensureAdminOrOwningDoctor($request, $doctorId);

        if ($this->doctors->findById($doctorId) === null) {
            throw new ApiException('پزشک موردنظر یافت نشد.', 404);
        }

        $filters = $this->extractDateFilters($request);
        if ($request->query('status') !== null && $request->query('status') !== '') {
            $filters['status'] = (string) $request->query('status');
        }

        Response::success($this->slots->listAllForDoctor($doctorId, $filters), 'Doctor slots retrieved.');
    }

    public function availableSlots(Request $request, array $params): void
    {
        $doctorId = $this->parseId($params['id'] ?? '', 'doctor');
        $doctor = $this->doctors->findById($doctorId, true);
        if ($doctor === null) {
            throw new ApiException('پزشک موردنظر یافت نشد یا غیرفعال است.', 404);
        }

        $filters = $this->extractDateFilters($request);
        $slots = $this->slots->listAvailableForDoctor($doctorId, $filters);

        Response::success([
            'doctor' => [
                'id' => $doctor['id'],
                'name' => $doctor['name'],
                'specialty' => $doctor['specialty'],
            ],
            'clinic' => $doctor['clinic'],
            'slots' => $slots,
        ], 'Available slots retrieved.');
    }

    public function blockSlot(Request $request, array $params): void
    {
        $slotId = $this->parseId($params['id'] ?? '', 'slot');
        $existing = $this->slots->findById($slotId);
        if ($existing === null) {
            throw new ApiException('زمان نوبت موردنظر یافت نشد.', 404);
        }
        $this->ensureAdminOrOwningDoctor($request, (int) $existing['doctor_id']);
        $reason = $request->input('reason');
        $slot = $this->scheduleService->blockSlot($slotId, is_string($reason) ? trim($reason) : null);
        Response::success($slot, 'Slot blocked successfully.');
    }

    public function unblockSlot(Request $request, array $params): void
    {
        $slotId = $this->parseId($params['id'] ?? '', 'slot');
        $existing = $this->slots->findById($slotId);
        if ($existing === null) {
            throw new ApiException('زمان نوبت موردنظر یافت نشد.', 404);
        }
        $this->ensureAdminOrOwningDoctor($request, (int) $existing['doctor_id']);
        $slot = $this->scheduleService->unblockSlot($slotId);
        Response::success($slot, 'Slot unblocked successfully.');
    }

    public function blockDayOrRange(Request $request, array $params): void
    {
        $doctorId = $this->parseId($params['id'] ?? '', 'doctor');
        $this->ensureAdminOrOwningDoctor($request, $doctorId);
        $result = $this->scheduleService->blockDayOrRange($doctorId, $request->all());
        Response::success($result, 'Slots blocked successfully.');
    }

    private function ensureAdminOrOwningDoctor(Request $request, int $doctorId): void
    {
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('برای دسترسی به این بخش باید وارد حساب کاربری خود شوید.', 401);
        }
        if ($user['role'] === 'admin') {
            return;
        }
        if ($user['role'] === 'doctor' && (int) ($user['doctor']['id'] ?? 0) === $doctorId) {
            return;
        }
        throw new ApiException('شما مجوز دسترسی به برنامه کاری این پزشک را ندارید.', 403);
    }

    private function extractDateFilters(Request $request): array
    {
        $filters = [];
        foreach (['date', 'from', 'to'] as $key) {
            $value = $request->query($key);
            if ($value !== null && trim((string) $value) !== '') {
                $date = trim((string) $value);
                if (!Validator::isValidDate($date)) {
                    $label = match ($key) {
                        'date' => 'تاریخ',
                        'from' => 'تاریخ شروع',
                        'to' => 'تاریخ پایان',
                        default => $key,
                    };
                    throw new ApiException("فرمت {$label} معتبر نیست. فرمت مجاز YYYY-MM-DD است.", 422);
                }
                $filters[$key] = $date;
            }
        }
        return $filters;
    }

    private function parseId(string $raw, string $label): int
    {
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            $persianLabel = match ($label) {
                'doctor' => 'پزشک',
                'working hour' => 'ساعت کاری',
                'slot' => 'زمان نوبت',
                default => $label,
            };
            throw new ApiException("شناسه {$persianLabel} معتبر نیست.", 400);
        }
        return (int) $raw;
    }
}
