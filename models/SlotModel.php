<?php

declare(strict_types=1);

final class SlotModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.id, s.doctor_id, s.clinic_id, s.working_hour_id,
                    s.slot_date, s.start_time, s.end_time, s.status, s.block_reason,
                    s.created_at, s.updated_at
             FROM appointment_slots s
             WHERE s.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $this->format($row) : null;
    }

    /**
     * Lock a slot row for update inside an active DB transaction.
     */
    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.id, s.doctor_id, s.clinic_id, s.working_hour_id,
                    s.slot_date, s.start_time, s.end_time, s.status, s.block_reason
             FROM appointment_slots s
             WHERE s.id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $this->format($row) : null;
    }

    public function createIgnore(array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO appointment_slots
                (doctor_id, clinic_id, working_hour_id, slot_date, start_time, end_time, status)
             VALUES
                (:doctor_id, :clinic_id, :working_hour_id, :slot_date, :start_time, :end_time, :status)'
        );
        $stmt->execute([
            ':doctor_id' => $data['doctor_id'],
            ':clinic_id' => $data['clinic_id'],
            ':working_hour_id' => $data['working_hour_id'] ?? null,
            ':slot_date' => $data['slot_date'],
            ':start_time' => $data['start_time'],
            ':end_time' => $data['end_time'],
            ':status' => $data['status'] ?? 'available',
        ]);

        return $stmt->rowCount() > 0;
    }

    public function listAvailableForDoctor(int $doctorId, array $filters = []): array
    {
        $conditions = [
            's.doctor_id = :doctor_id',
            "s.status = 'available'",
            's.clinic_id = d.clinic_id',
            'd.is_active = 1',
            'u.is_active = 1',
            'c.is_active = 1',
            'TIMESTAMP(s.slot_date, s.start_time) > NOW()',
        ];
        $params = [':doctor_id' => $doctorId];

        if (!empty($filters['date'])) {
            $conditions[] = 's.slot_date = :slot_date';
            $params[':slot_date'] = $filters['date'];
        }
        if (!empty($filters['from'])) {
            $conditions[] = 's.slot_date >= :from_date';
            $params[':from_date'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $conditions[] = 's.slot_date <= :to_date';
            $params[':to_date'] = $filters['to'];
        }

        $where = implode(' AND ', $conditions);
        $sql = "SELECT s.id, s.doctor_id, s.clinic_id, s.working_hour_id,
                       s.slot_date, s.start_time, s.end_time, s.status, s.block_reason,
                       c.name AS clinic_name
                FROM appointment_slots s
                INNER JOIN doctors d ON d.id = s.doctor_id
                INNER JOIN users u ON u.id = d.user_id
                INNER JOIN clinics c ON c.id = s.clinic_id
                WHERE {$where}
                ORDER BY s.slot_date ASC, s.start_time ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map([$this, 'format'], $stmt->fetchAll());
    }

    public function listAllForDoctor(int $doctorId, array $filters = []): array
    {
        $conditions = ['s.doctor_id = :doctor_id'];
        $params = [':doctor_id' => $doctorId];

        if (!empty($filters['date'])) {
            $conditions[] = 's.slot_date = :slot_date';
            $params[':slot_date'] = $filters['date'];
        }
        if (!empty($filters['from'])) {
            $conditions[] = 's.slot_date >= :from_date';
            $params[':from_date'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $conditions[] = 's.slot_date <= :to_date';
            $params[':to_date'] = $filters['to'];
        }
        if (!empty($filters['status'])) {
            $conditions[] = 's.status = :status';
            $params[':status'] = $filters['status'];
        }

        $where = implode(' AND ', $conditions);
        $sql = "SELECT s.id, s.doctor_id, s.clinic_id, s.working_hour_id,
                       s.slot_date, s.start_time, s.end_time, s.status, s.block_reason,
                       c.name AS clinic_name
                FROM appointment_slots s
                INNER JOIN clinics c ON c.id = s.clinic_id
                WHERE {$where}
                ORDER BY s.slot_date ASC, s.start_time ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map([$this, 'format'], $stmt->fetchAll());
    }

    public function updateStatus(int $id, string $status, ?string $blockReason = null): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE appointment_slots
             SET status = :status, block_reason = :block_reason
             WHERE id = :id'
        );
        return $stmt->execute([
            ':status' => $status,
            ':block_reason' => $blockReason,
            ':id' => $id,
        ]);
    }

    public function blockByDoctorDateRange(
        int $doctorId,
        string $date,
        ?string $startTime = null,
        ?string $endTime = null,
        ?string $reason = null
    ): int {
        $conditions = [
            'doctor_id = :doctor_id',
            'slot_date = :slot_date',
            "status = 'available'",
        ];
        $params = [
            ':doctor_id' => $doctorId,
            ':slot_date' => $date,
            ':reason' => $reason,
        ];

        if ($startTime !== null && $endTime !== null) {
            $conditions[] = 'start_time >= :start_time AND end_time <= :end_time';
            $params[':start_time'] = $startTime;
            $params[':end_time'] = $endTime;
        }

        $where = implode(' AND ', $conditions);
        $stmt = $this->pdo->prepare(
            "UPDATE appointment_slots
             SET status = 'blocked', block_reason = :reason
             WHERE {$where}"
        );
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function syncClinicForDoctor(int $doctorId, int $clinicId): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE appointment_slots
             SET clinic_id = :clinic_id
             WHERE doctor_id = :doctor_id
               AND status IN ('available', 'blocked')
               AND clinic_id <> :clinic_id_check"
        );
        $stmt->execute([
            ':clinic_id' => $clinicId,
            ':doctor_id' => $doctorId,
            ':clinic_id_check' => $clinicId,
        ]);
        return $stmt->rowCount();
    }

    private function format(array $row): array
    {
        $formatted = [
            'id' => (int) $row['id'],
            'doctor_id' => (int) $row['doctor_id'],
            'clinic_id' => (int) $row['clinic_id'],
            'working_hour_id' => $row['working_hour_id'] !== null ? (int) $row['working_hour_id'] : null,
            'slot_date' => $row['slot_date'],
            'start_time' => $row['start_time'],
            'end_time' => $row['end_time'],
            'status' => $row['status'],
            'block_reason' => $row['block_reason'],
        ];

        if (isset($row['clinic_name'])) {
            $formatted['clinic_name'] = $row['clinic_name'];
        }

        return $formatted;
    }
}
