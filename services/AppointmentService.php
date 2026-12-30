<?php

declare(strict_types=1);

final class AppointmentService
{
    private AppointmentModel $appointments;
    private SlotModel $slots;
    private DoctorModel $doctors;
    private PatientModel $patients;

    public function __construct(private readonly PDO $pdo)
    {
        $this->appointments = new AppointmentModel($pdo);
        $this->slots = new SlotModel($pdo);
        $this->doctors = new DoctorModel($pdo);
        $this->patients = new PatientModel($pdo);
    }

    /**
     * Book an appointment atomically using a transaction + SELECT ... FOR UPDATE.
     */
    public function bookAppointment(array $authUser, array $data): array
    {
        $validator = new Validator();
        $validator->passes($data, [
            'slot_id' => 'required|integer|min:1',
            'patient_id' => 'sometimes|integer|min:1',
            'notes' => 'sometimes|nullable|string|max:1000',
        ]);

        $slotId = (int) $data['slot_id'];
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;

        if ($authUser['role'] === 'patient') {
            $patientId = (int) ($authUser['patient']['id'] ?? 0);
            if ($patientId <= 0) {
                throw new ApiException('پروفایل بیمار یافت نشد.', 404);
            }
        } elseif ($authUser['role'] === 'admin') {
            if (empty($data['patient_id'])) {
                throw new ApiException('برای ثبت نوبت توسط ادمین، انتخاب بیمار (patient_id) الزامی است.', 422, [
                    'patient_id' => 'فیلد بیمار الزامی است.',
                ]);
            }
            $patient = $this->patients->findById((int) $data['patient_id']);
            if ($patient === null) {
                throw new ApiException('بیمار موردنظر یافت نشد.', 404);
            }
            $patientId = $patient['id'];
        } else {
            throw new ApiException('فقط بیماران یا ادمین می‌توانند نوبت رزرو کنند.', 403);
        }

        $this->pdo->beginTransaction();
        try {
            // Lock the slot row to prevent concurrent double-booking.
            $slot = $this->slots->findByIdForUpdate($slotId);
            if ($slot === null) {
                throw new ApiException('زمان نوبت موردنظر یافت نشد.', 404);
            }

            if ($slot['status'] !== 'available') {
                $message = $slot['status'] === 'booked'
                    ? 'این زمان قبلاً توسط بیمار دیگری رزرو شده است.'
                    : 'این زمان مسدود یا غیرقابل رزرو است.';
                throw new ApiException($message, 409);
            }

            $slotDateTime = new DateTimeImmutable($slot['slot_date'] . ' ' . $slot['start_time']);
            if ($slotDateTime <= new DateTimeImmutable('now')) {
                throw new ApiException('امکان رزرو زمان‌های گذشته وجود ندارد.', 422);
            }

            $doctor = $this->doctors->findById($slot['doctor_id'], true);
            if ($doctor === null) {
                throw new ApiException('این پزشک یا کلینیک در حال حاضر غیرفعال است.', 422);
            }

            // Ensure slot clinic matches doctor's assigned clinic.
            if ($slot['clinic_id'] !== $doctor['clinic_id']) {
                throw new ApiException('این زمان نوبت مربوط به کلینیک فعال پزشک نیست.', 422);
            }

            $appointmentId = $this->appointments->create([
                'patient_id' => $patientId,
                'doctor_id' => $slot['doctor_id'],
                'clinic_id' => $slot['clinic_id'],
                'slot_id' => $slotId,
                'appointment_date' => $slot['slot_date'],
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
                'status' => 'Confirmed',
                'notes' => $notes,
            ]);

            $this->slots->updateStatus($slotId, 'booked', null);

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // Unique constraint fallback on active_slot_id
            if ($e->getCode() === '23000') {
                throw new ApiException('این زمان قبلاً توسط بیمار دیگری رزرو شده است.', 409);
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->appointments->findById($appointmentId) ?? [];
    }

    /**
     * Cancel an appointment (soft cancel: status becomes 'Cancelled', never deleted).
     */
    public function cancelAppointment(int $appointmentId, array $authUser, ?string $reason = null): array
    {
        $this->pdo->beginTransaction();
        try {
            $appointment = $this->appointments->findByIdForUpdate($appointmentId);
            if ($appointment === null) {
                throw new ApiException('نوبت موردنظر یافت نشد.', 404);
            }

            if ($authUser['role'] === 'patient') {
                $patientId = (int) ($authUser['patient']['id'] ?? 0);
                if ((int) $appointment['patient_id'] !== $patientId) {
                    throw new ApiException('شما فقط مجاز به لغو نوبت‌های خودتان هستید.', 403);
                }
            } elseif ($authUser['role'] === 'doctor') {
                $doctorId = (int) ($authUser['doctor']['id'] ?? 0);
                if ((int) $appointment['doctor_id'] !== $doctorId) {
                    throw new ApiException('شما فقط مجاز به لغو نوبت‌های خودتان هستید.', 403);
                }
            } elseif ($authUser['role'] !== 'admin') {
                throw new ApiException('شما مجوز لغو این نوبت را ندارید.', 403);
            }

            if ($appointment['status'] === 'Cancelled') {
                throw new ApiException('این نوبت قبلاً لغو شده است.', 409);
            }

            if ($appointment['status'] === 'Completed') {
                throw new ApiException('امکان لغو نوبت‌های تکمیل‌شده وجود ندارد.', 422);
            }

            $this->appointments->cancel($appointmentId, (int) $authUser['id'], $reason);

            // Re-open the slot for future bookings if it is still in the future.
            $slot = $this->slots->findByIdForUpdate((int) $appointment['slot_id']);
            if ($slot !== null && $slot['status'] === 'booked') {
                $slotDateTime = new DateTimeImmutable($slot['slot_date'] . ' ' . $slot['start_time']);
                if ($slotDateTime > new DateTimeImmutable('now')) {
                    $this->slots->updateStatus($slot['id'], 'available', null);
                }
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->appointments->findById($appointmentId) ?? [];
    }

    public function updateStatus(int $appointmentId, string $newStatus, array $authUser, ?string $reason = null): array
    {
        $allowed = ['Pending', 'Confirmed', 'Cancelled', 'Completed'];
        if (!in_array($newStatus, $allowed, true)) {
            throw new ApiException('مقدار وضعیت نوبت معتبر نیست.', 422, [
                'status' => 'وضعیت باید یکی از موارد مجاز باشد: ' . implode('، ', $allowed) . '.',
            ]);
        }

        if ($newStatus === 'Cancelled') {
            return $this->cancelAppointment($appointmentId, $authUser, $reason);
        }

        $appointment = $this->appointments->findById($appointmentId);
        if ($appointment === null) {
            throw new ApiException('نوبت موردنظر یافت نشد.', 404);
        }

        if ($authUser['role'] === 'doctor') {
            $doctorId = (int) ($authUser['doctor']['id'] ?? 0);
            if ((int) $appointment['doctor_id'] !== $doctorId) {
                throw new ApiException('شما فقط مجاز به تغییر وضعیت نوبت‌های خودتان هستید.', 403);
            }
        } elseif ($authUser['role'] !== 'admin') {
            throw new ApiException('شما مجوز تغییر وضعیت این نوبت را ندارید.', 403);
        }

        if ($appointment['status'] === 'Cancelled') {
            throw new ApiException('امکان تغییر وضعیت نوبت لغوشده وجود ندارد.', 422);
        }

        $this->appointments->updateStatus($appointmentId, $newStatus);
        return $this->appointments->findById($appointmentId) ?? [];
    }
}
