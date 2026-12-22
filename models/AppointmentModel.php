<?php

declare(strict_types=1);

final class AppointmentModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO appointments
                (patient_id, doctor_id, clinic_id, slot_id, appointment_date, start_time, end_time, status, notes)
             VALUES
                (:patient_id, :doctor_id, :clinic_id, :slot_id, :appointment_date, :start_time, :end_time, :status, :notes)'
        );
        $stmt->execute([
            ':patient_id' => $data['patient_id'],
            ':doctor_id' => $data['doctor_id'],
            ':clinic_id' => $data['clinic_id'],
            ':slot_id' => $data['slot_id'],
            ':appointment_date' => $data['appointment_date'],
            ':start_time' => $data['start_time'],
            ':end_time' => $data['end_time'],
            ':status' => $data['status'] ?? 'Confirmed',
            ':notes' => $data['notes'] ?? null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $sql = $this->baseSelect() . ' WHERE a.id = :id LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $this->format($row) : null;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, patient_id, doctor_id, clinic_id, slot_id, appointment_date, start_time, end_time, status
             FROM appointments
             WHERE id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function list(array $filters = []): array
    {
        $conditions = [];
        $params = [];

        if (!empty($filters['patient_id'])) {
            $conditions[] = 'a.patient_id = :patient_id';
            $params[':patient_id'] = (int) $filters['patient_id'];
        }
        if (!empty($filters['doctor_id'])) {
            $conditions[] = 'a.doctor_id = :doctor_id';
            $params[':doctor_id'] = (int) $filters['doctor_id'];
        }
        if (!empty($filters['clinic_id'])) {
            $conditions[] = 'a.clinic_id = :clinic_id';
            $params[':clinic_id'] = (int) $filters['clinic_id'];
        }
        if (!empty($filters['status'])) {
            $conditions[] = 'a.status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['date'])) {
            $conditions[] = 'a.appointment_date = :appointment_date';
            $params[':appointment_date'] = $filters['date'];
        }
        if (!empty($filters['from'])) {
            $conditions[] = 'a.appointment_date >= :from_date';
            $params[':from_date'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $conditions[] = 'a.appointment_date <= :to_date';
            $params[':to_date'] = $filters['to'];
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $sql = $this->baseSelect() . " {$where} ORDER BY a.appointment_date DESC, a.start_time DESC, a.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map([$this, 'format'], $stmt->fetchAll());
    }

    public function cancel(int $id, int $cancelledByUserId, ?string $reason = null): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE appointments
             SET status = 'Cancelled',
                 cancellation_reason = :reason,
                 cancelled_by_user_id = :cancelled_by_user_id,
                 cancelled_at = NOW()
             WHERE id = :id"
        );
        return $stmt->execute([
            ':id' => $id,
            ':reason' => $reason,
            ':cancelled_by_user_id' => $cancelledByUserId,
        ]);
    }

    public function updateStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE appointments SET status = :status WHERE id = :id'
        );
        return $stmt->execute([':status' => $status, ':id' => $id]);
    }

    public function dashboardStats(): array
    {
        $stmt = $this->pdo->query(
            "SELECT
                (SELECT COUNT(*) FROM clinics WHERE is_active = 1) AS active_clinics,
                (SELECT COUNT(*) FROM doctors WHERE is_active = 1) AS active_doctors,
                (SELECT COUNT(*) FROM patients) AS total_patients,
                (SELECT COUNT(*) FROM appointments) AS total_appointments,
                (SELECT COUNT(*) FROM appointments WHERE status = 'Pending') AS pending_appointments,
                (SELECT COUNT(*) FROM appointments WHERE status = 'Confirmed') AS confirmed_appointments,
                (SELECT COUNT(*) FROM appointments WHERE status = 'Cancelled') AS cancelled_appointments,
                (SELECT COUNT(*) FROM appointments WHERE status = 'Completed') AS completed_appointments"
        );
        $row = $stmt->fetch() ?: [];
        return array_map('intval', $row);
    }

    private function baseSelect(): string
    {
        return 'SELECT a.id, a.patient_id, a.doctor_id, a.clinic_id, a.slot_id,
                       a.appointment_date, a.start_time, a.end_time, a.status,
                       a.notes, a.cancellation_reason, a.cancelled_by_user_id, a.cancelled_at,
                       a.created_at, a.updated_at,
                       pu.name AS patient_name, pu.mobile AS patient_mobile,
                       du.name AS doctor_name, d.specialty AS doctor_specialty, d.medical_license_number AS doctor_license,
                       c.name AS clinic_name, c.address AS clinic_address
                FROM appointments a
                INNER JOIN patients p ON p.id = a.patient_id
                INNER JOIN users pu ON pu.id = p.user_id
                INNER JOIN doctors d ON d.id = a.doctor_id
                INNER JOIN users du ON du.id = d.user_id
                INNER JOIN clinics c ON c.id = a.clinic_id';
    }

    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'patient_id' => (int) $row['patient_id'],
            'doctor_id' => (int) $row['doctor_id'],
            'clinic_id' => (int) $row['clinic_id'],
            'slot_id' => (int) $row['slot_id'],
            'appointment_date' => $row['appointment_date'],
            'start_time' => $row['start_time'],
            'end_time' => $row['end_time'],
            'status' => $row['status'],
            'notes' => $row['notes'],
            'cancellation_reason' => $row['cancellation_reason'],
            'cancelled_by_user_id' => $row['cancelled_by_user_id'] !== null ? (int) $row['cancelled_by_user_id'] : null,
            'cancelled_at' => $row['cancelled_at'],
            'patient' => [
                'id' => (int) $row['patient_id'],
                'name' => $row['patient_name'],
                'mobile' => $row['patient_mobile'],
            ],
            'doctor' => [
                'id' => (int) $row['doctor_id'],
                'name' => $row['doctor_name'],
                'specialty' => $row['doctor_specialty'],
                'medical_license_number' => $row['doctor_license'],
            ],
            'clinic' => [
                'id' => (int) $row['clinic_id'],
                'name' => $row['clinic_name'],
                'address' => $row['clinic_address'],
            ],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
