<?php

declare(strict_types=1);

final class ScheduleService
{
    private DoctorModel $doctors;
    private WorkingHourModel $workingHours;
    private SlotModel $slots;

    public function __construct(private readonly PDO $pdo)
    {
        $this->doctors = new DoctorModel($pdo);
        $this->workingHours = new WorkingHourModel($pdo);
        $this->slots = new SlotModel($pdo);
    }

    public function createWorkingHour(int $doctorId, array $data): array
    {
        $doctor = $this->doctors->findById($doctorId);
        if ($doctor === null) {
            throw new ApiException('پزشک موردنظر یافت نشد.', 404);
        }

        $validator = new Validator();
        $validator->passes($data, [
            'day_of_week' => 'required|integer|min:0|max:6',
            'start_time' => 'required|time',
            'end_time' => 'required|time',
            'slot_duration_minutes' => 'required|integer|min:5|max:240',
            'is_active' => 'sometimes|boolean',
        ]);

        // Enforce single clinic per doctor rule.
        if (isset($data['clinic_id']) && (int) $data['clinic_id'] !== $doctor['clinic_id']) {
            throw new ApiException('ساعت کاری باید مربوط به کلینیک ثبت‌شده برای همین پزشک باشد.', 422, [
                'clinic_id' => 'این پزشک فقط در کلینیک با شناسه ' . $doctor['clinic_id'] . ' فعالیت می‌کند.',
            ]);
        }

        $dayOfWeek = (int) $data['day_of_week'];
        $startTime = Validator::normalizeTime((string) $data['start_time']);
        $endTime = Validator::normalizeTime((string) $data['end_time']);
        $duration = (int) $data['slot_duration_minutes'];

        if ($endTime <= $startTime) {
            throw new ApiException('ساعت پایان باید بعد از ساعت شروع باشد.', 422, [
                'end_time' => 'ساعت پایان باید دیرتر از ساعت شروع باشد.',
            ]);
        }

        $isActive = array_key_exists('is_active', $data) ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : true;
        if ($isActive && $this->workingHours->hasOverlap($doctorId, $dayOfWeek, $startTime, $endTime)) {
            throw new ApiException('این بازه زمانی با برنامه کاری فعال دیگری در همین روز هم‌پوشانی دارد.', 409);
        }

        $id = $this->workingHours->create([
            'doctor_id' => $doctorId,
            'clinic_id' => $doctor['clinic_id'],
            'day_of_week' => $dayOfWeek,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'slot_duration_minutes' => $duration,
            'is_active' => $isActive,
        ]);

        return $this->workingHours->findById($id) ?? [];
    }

    public function updateWorkingHour(int $id, array $data): array
    {
        $existing = $this->workingHours->findById($id);
        if ($existing === null) {
            throw new ApiException('ساعت کاری موردنظر یافت نشد.', 404);
        }

        $validator = new Validator();
        $validator->passes($data, [
            'day_of_week' => 'sometimes|integer|min:0|max:6',
            'start_time' => 'sometimes|time',
            'end_time' => 'sometimes|time',
            'slot_duration_minutes' => 'sometimes|integer|min:5|max:240',
            'is_active' => 'sometimes|boolean',
        ]);

        $dayOfWeek = isset($data['day_of_week']) ? (int) $data['day_of_week'] : $existing['day_of_week'];
        $startTime = isset($data['start_time']) ? Validator::normalizeTime((string) $data['start_time']) : $existing['start_time'];
        $endTime = isset($data['end_time']) ? Validator::normalizeTime((string) $data['end_time']) : $existing['end_time'];
        $duration = isset($data['slot_duration_minutes']) ? (int) $data['slot_duration_minutes'] : $existing['slot_duration_minutes'];
        $isActive = array_key_exists('is_active', $data)
            ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
            : $existing['is_active'];

        if ($endTime <= $startTime) {
            throw new ApiException('ساعت پایان باید بعد از ساعت شروع باشد.', 422);
        }

        if ($isActive && $this->workingHours->hasOverlap($existing['doctor_id'], $dayOfWeek, $startTime, $endTime, $id)) {
            throw new ApiException('بازه زمانی ویرایش‌شده با برنامه کاری فعال دیگری هم‌پوشانی دارد.', 409);
        }

        $this->workingHours->update($id, [
            'day_of_week' => $dayOfWeek,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'slot_duration_minutes' => $duration,
            'is_active' => $isActive,
        ]);

        return $this->workingHours->findById($id) ?? [];
    }

    /**
     * Generate concrete appointment slots for a specific date or date range.
     * Supports two modes:
     * 1) Explicit window: date + start_time + end_time + slot_duration_minutes
     * 2) From active working hours: date (or start_date + end_date)
     */
    public function generateSlots(int $doctorId, array $data): array
    {
        $doctor = $this->doctors->findById($doctorId);
        if ($doctor === null) {
            throw new ApiException('پزشک موردنظر یافت نشد.', 404);
        }
        if (!$doctor['is_active'] || !$doctor['clinic']['is_active']) {
            throw new ApiException('امکان تعریف زمان نوبت برای پزشک یا کلینیک غیرفعال وجود ندارد.', 422);
        }

        $validator = new Validator();
        $validator->passes($data, [
            'date' => 'sometimes|date',
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date',
            'start_time' => 'sometimes|time',
            'end_time' => 'sometimes|time',
            'slot_duration_minutes' => 'sometimes|integer|min:5|max:240',
        ]);

        $today = new DateTimeImmutable('today');
        $created = 0;
        $skipped = 0;

        // Mode 1: explicit window for a single date
        if (isset($data['date'], $data['start_time'], $data['end_time'])) {
            $dateStr = (string) $data['date'];
            $dateObj = new DateTimeImmutable($dateStr);
            if ($dateObj < $today) {
                throw new ApiException('امکان تعریف زمان نوبت برای تاریخ‌های گذشته وجود ندارد.', 422);
            }

            $startTime = Validator::normalizeTime((string) $data['start_time']);
            $endTime = Validator::normalizeTime((string) $data['end_time']);
            $duration = (int) ($data['slot_duration_minutes'] ?? 30);

            if ($endTime <= $startTime) {
                throw new ApiException('ساعت پایان باید بعد از ساعت شروع باشد.', 422);
            }

            // Ensure explicit window falls inside at least one active working hour for that day.
            $dayOfWeek = (int) $dateObj->format('w');
            $daySchedules = $this->workingHours->listActiveForDoctorAndDay($doctorId, $dayOfWeek);
            $matchedWorkingHourId = null;
            foreach ($daySchedules as $wh) {
                if ($startTime >= $wh['start_time'] && $endTime <= $wh['end_time']) {
                    $matchedWorkingHourId = $wh['id'];
                    break;
                }
            }

            if ($matchedWorkingHourId === null) {
                throw new ApiException(
                    'بازه زمانی درخواستی خارج از ساعات کاری فعال پزشک در این روز است.',
                    422
                );
            }

            [$c, $s] = $this->generateWindowSlots(
                $doctorId,
                $doctor['clinic_id'],
                $matchedWorkingHourId,
                $dateStr,
                $startTime,
                $endTime,
                $duration
            );
            $created += $c;
            $skipped += $s;

            return [
                'created_count' => $created,
                'skipped_count' => $skipped,
                'date' => $dateStr,
            ];
        }

        // Mode 2: from active working hours for date or date range
        $startDateStr = (string) ($data['date'] ?? $data['start_date'] ?? '');
        $endDateStr = (string) ($data['date'] ?? $data['end_date'] ?? $startDateStr);

        if ($startDateStr === '') {
            throw new ApiException('لطفاً تاریخ (date) یا بازه تاریخ (start_date و end_date) را وارد کنید.', 422);
        }

        $startDate = new DateTimeImmutable($startDateStr);
        $endDate = new DateTimeImmutable($endDateStr);

        if ($endDate < $startDate) {
            throw new ApiException('تاریخ پایان باید مساوی یا بعد از تاریخ شروع باشد.', 422);
        }
        if ($startDate < $today) {
            throw new ApiException('امکان تعریف زمان نوبت برای تاریخ‌های گذشته وجود ندارد.', 422);
        }
        if ($startDate->diff($endDate)->days > 62) {
            throw new ApiException('بازه زمانی در هر درخواست نمی‌تواند بیشتر از ۶۲ روز باشد.', 422);
        }

        $cursor = $startDate;
        while ($cursor <= $endDate) {
            $dayOfWeek = (int) $cursor->format('w');
            $dateStr = $cursor->format('Y-m-d');
            $schedules = $this->workingHours->listActiveForDoctorAndDay($doctorId, $dayOfWeek);

            foreach ($schedules as $wh) {
                [$c, $s] = $this->generateWindowSlots(
                    $doctorId,
                    $doctor['clinic_id'],
                    $wh['id'],
                    $dateStr,
                    $wh['start_time'],
                    $wh['end_time'],
                    $wh['slot_duration_minutes']
                );
                $created += $c;
                $skipped += $s;
            }

            $cursor = $cursor->modify('+1 day');
        }

        return [
            'created_count' => $created,
            'skipped_count' => $skipped,
            'start_date' => $startDateStr,
            'end_date' => $endDateStr,
        ];
    }

    public function blockSlot(int $slotId, ?string $reason = null): array
    {
        $slot = $this->slots->findById($slotId);
        if ($slot === null) {
            throw new ApiException('زمان نوبت موردنظر یافت نشد.', 404);
        }

        if ($slot['status'] === 'booked') {
            throw new ApiException('امکان مسدود کردن نوبت رزروشده وجود ندارد.', 409);
        }

        $this->slots->updateStatus($slotId, 'blocked', $reason);
        return $this->slots->findById($slotId) ?? [];
    }

    public function unblockSlot(int $slotId): array
    {
        $slot = $this->slots->findById($slotId);
        if ($slot === null) {
            throw new ApiException('زمان نوبت موردنظر یافت نشد.', 404);
        }

        if ($slot['status'] === 'booked') {
            throw new ApiException('این زمان در حال حاضر رزرو شده و قابل آزادسازی نیست.', 409);
        }

        $this->slots->updateStatus($slotId, 'available', null);
        return $this->slots->findById($slotId) ?? [];
    }

    public function blockDayOrRange(int $doctorId, array $data): array
    {
        $doctor = $this->doctors->findById($doctorId);
        if ($doctor === null) {
            throw new ApiException('پزشک موردنظر یافت نشد.', 404);
        }

        $validator = new Validator();
        $validator->passes($data, [
            'date' => 'required|date',
            'start_time' => 'sometimes|nullable|time',
            'end_time' => 'sometimes|nullable|time',
            'reason' => 'sometimes|nullable|string|max:255',
        ]);

        $date = (string) $data['date'];
        $startTime = isset($data['start_time']) && $data['start_time'] !== ''
            ? Validator::normalizeTime((string) $data['start_time'])
            : null;
        $endTime = isset($data['end_time']) && $data['end_time'] !== ''
            ? Validator::normalizeTime((string) $data['end_time'])
            : null;

        if (($startTime !== null && $endTime === null) || ($startTime === null && $endTime !== null)) {
            throw new ApiException('برای مسدود کردن بازه زمانی، وارد کردن هر دو مقدار ساعت شروع و ساعت پایان الزامی است.', 422);
        }
        if ($startTime !== null && $endTime !== null && $endTime <= $startTime) {
            throw new ApiException('ساعت پایان باید بعد از ساعت شروع باشد.', 422);
        }

        $reason = isset($data['reason']) ? trim((string) $data['reason']) : null;
        $blockedCount = $this->slots->blockByDoctorDateRange($doctorId, $date, $startTime, $endTime, $reason);

        return [
            'doctor_id' => $doctorId,
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'blocked_count' => $blockedCount,
        ];
    }

    /**
     * @return array{0: int, 1: int} [created, skipped]
     */
    private function generateWindowSlots(
        int $doctorId,
        int $clinicId,
        ?int $workingHourId,
        string $dateStr,
        string $startTime,
        string $endTime,
        int $durationMinutes
    ): array {
        $now = new DateTimeImmutable('now');
        $current = new DateTimeImmutable("{$dateStr} {$startTime}");
        $windowEnd = new DateTimeImmutable("{$dateStr} {$endTime}");

        $created = 0;
        $skipped = 0;

        while (true) {
            $slotEnd = $current->modify("+{$durationMinutes} minutes");
            if ($slotEnd > $windowEnd) {
                break;
            }

            if ($current <= $now) {
                $skipped++;
                $current = $slotEnd;
                continue;
            }

            $inserted = $this->slots->createIgnore([
                'doctor_id' => $doctorId,
                'clinic_id' => $clinicId,
                'working_hour_id' => $workingHourId,
                'slot_date' => $dateStr,
                'start_time' => $current->format('H:i:s'),
                'end_time' => $slotEnd->format('H:i:s'),
                'status' => 'available',
            ]);

            if ($inserted) {
                $created++;
            } else {
                $skipped++;
            }

            $current = $slotEnd;
        }

        return [$created, $skipped];
    }
}
