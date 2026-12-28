<?php

declare(strict_types=1);

final class WorkingHourModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function listByDoctor(int $doctorId, bool $onlyActive = false): array
    {
        $extra = $onlyActive ? 'AND wh.is_active = 1' : '';
        $stmt = $this->pdo->prepare(
            "SELECT wh.id, wh.doctor_id, wh.clinic_id, wh.day_of_week,
                    wh.start_time, wh.end_time, wh.slot_duration_minutes,
                    wh.is_active, wh.created_at, wh.updated_at,
                    c.name AS clinic_name
             FROM doctor_working_hours wh
             INNER JOIN clinics c ON c.id = wh.clinic_id
             WHERE wh.doctor_id = :doctor_id {$extra}
             ORDER BY wh.day_of_week ASC, wh.start_time ASC"
        );
        $stmt->execute([':doctor_id' => $doctorId]);
        return array_map([$this, 'format'], $stmt->fetchAll());
    }

    public function listActiveForDoctorAndDay(int $doctorId, int $dayOfWeek): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, doctor_id, clinic_id, day_of_week, start_time, end_time, slot_duration_minutes, is_active
             FROM doctor_working_hours
             WHERE doctor_id = :doctor_id
               AND day_of_week = :day_of_week
               AND is_active = 1
             ORDER BY start_time ASC'
        );
        $stmt->execute([
            ':doctor_id' => $doctorId,
            ':day_of_week' => $dayOfWeek,
        ]);
        return array_map([$this, 'format'], $stmt->fetchAll());
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT wh.id, wh.doctor_id, wh.clinic_id, wh.day_of_week,
                    wh.start_time, wh.end_time, wh.slot_duration_minutes,
                    wh.is_active, wh.created_at, wh.updated_at,
                    c.name AS clinic_name
             FROM doctor_working_hours wh
             INNER JOIN clinics c ON c.id = wh.clinic_id
             WHERE wh.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $this->format($row) : null;
    }

    public function hasOverlap(
        int $doctorId,
        int $dayOfWeek,
        string $startTime,
        string $endTime,
        ?int $excludeId = null
    ): bool {
        $sql = 'SELECT 1 FROM doctor_working_hours
                WHERE doctor_id = :doctor_id
                  AND day_of_week = :day_of_week
                  AND is_active = 1
                  AND start_time < :end_time
                  AND end_time > :start_time';
        $params = [
            ':doctor_id' => $doctorId,
            ':day_of_week' => $dayOfWeek,
            ':start_time' => $startTime,
            ':end_time' => $endTime,
        ];

        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }

        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO doctor_working_hours
                (doctor_id, clinic_id, day_of_week, start_time, end_time, slot_duration_minutes, is_active)
             VALUES
                (:doctor_id, :clinic_id, :day_of_week, :start_time, :end_time, :slot_duration_minutes, :is_active)'
        );
        $stmt->execute([
            ':doctor_id' => $data['doctor_id'],
            ':clinic_id' => $data['clinic_id'],
            ':day_of_week' => $data['day_of_week'],
            ':start_time' => $data['start_time'],
            ':end_time' => $data['end_time'],
            ':slot_duration_minutes' => $data['slot_duration_minutes'],
            ':is_active' => isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $fields): bool
    {
        $allowed = ['day_of_week', 'start_time', 'end_time', 'slot_duration_minutes', 'is_active'];
        $sets = [];
        $params = [':id' => $id];

        foreach ($allowed as $column) {
            if (array_key_exists($column, $fields)) {
                $sets[] = "{$column} = :{$column}";
                $params[":{$column}"] = $column === 'is_active'
                    ? (int) (bool) $fields[$column]
                    : $fields[$column];
            }
        }

        if ($sets === []) {
            return false;
        }

        $sql = 'UPDATE doctor_working_hours SET ' . implode(', ', $sets) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE doctor_working_hours SET is_active = :is_active WHERE id = :id'
        );
        return $stmt->execute([':is_active' => (int) $isActive, ':id' => $id]);
    }

    public function syncClinicForDoctor(int $doctorId, int $clinicId): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE doctor_working_hours
             SET clinic_id = :clinic_id
             WHERE doctor_id = :doctor_id
               AND clinic_id <> :clinic_id_check'
        );
        $stmt->execute([
            ':clinic_id' => $clinicId,
            ':doctor_id' => $doctorId,
            ':clinic_id_check' => $clinicId,
        ]);
        return $stmt->rowCount();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM doctor_working_hours WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }

    private function format(array $row): array
    {
        $dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $dow = (int) $row['day_of_week'];

        $formatted = [
            'id' => (int) $row['id'],
            'doctor_id' => (int) $row['doctor_id'],
            'clinic_id' => (int) $row['clinic_id'],
            'day_of_week' => $dow,
            'day_name' => $dayNames[$dow] ?? 'Unknown',
            'start_time' => $row['start_time'],
            'end_time' => $row['end_time'],
            'slot_duration_minutes' => (int) $row['slot_duration_minutes'],
            'is_active' => (bool) $row['is_active'],
        ];

        if (isset($row['clinic_name'])) {
            $formatted['clinic_name'] = $row['clinic_name'];
        }
        if (isset($row['created_at'])) {
            $formatted['created_at'] = $row['created_at'];
            $formatted['updated_at'] = $row['updated_at'];
        }

        return $formatted;
    }
}
