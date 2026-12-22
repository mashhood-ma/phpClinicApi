<?php

declare(strict_types=1);

final class PatientModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO patients (user_id, registered_at) VALUES (:user_id, NOW())'
        );
        $stmt->execute([':user_id' => $userId]);
        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.user_id, p.registered_at,
                    u.name, u.mobile, u.email, u.is_active, u.created_at
             FROM patients p
             INNER JOIN users u ON u.id = p.user_id
             WHERE p.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $this->format($row) : null;
    }

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.user_id, p.registered_at,
                    u.name, u.mobile, u.email, u.is_active, u.created_at
             FROM patients p
             INNER JOIN users u ON u.id = p.user_id
             WHERE p.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $this->format($row) : null;
    }

    public function all(?string $search = null): array
    {
        $conditions = [];
        $params = [];

        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $conditions[] = '(u.name LIKE :search_name OR u.mobile LIKE :search_mobile)';
            $params[':search_name'] = $term;
            $params[':search_mobile'] = $term;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $sql = "SELECT p.id, p.user_id, p.registered_at,
                       u.name, u.mobile, u.email, u.is_active, u.created_at
                FROM patients p
                INNER JOIN users u ON u.id = p.user_id
                {$where}
                ORDER BY p.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map([$this, 'format'], $stmt->fetchAll());
    }

    public function listByDoctor(int $doctorId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT p.id, p.user_id, p.registered_at,
                    u.name, u.mobile, u.email, u.is_active, u.created_at,
                    (SELECT COUNT(*) FROM appointments a2 WHERE a2.patient_id = p.id AND a2.doctor_id = :doctor_id_count) AS appointments_count,
                    (SELECT MAX(a3.appointment_date) FROM appointments a3 WHERE a3.patient_id = p.id AND a3.doctor_id = :doctor_id_last) AS last_appointment_date
             FROM patients p
             INNER JOIN users u ON u.id = p.user_id
             INNER JOIN appointments a ON a.patient_id = p.id
             WHERE a.doctor_id = :doctor_id
             ORDER BY last_appointment_date DESC, p.id DESC'
        );
        $stmt->execute([
            ':doctor_id' => $doctorId,
            ':doctor_id_count' => $doctorId,
            ':doctor_id_last' => $doctorId,
        ]);

        return array_map(function (array $row): array {
            $data = $this->format($row);
            $data['appointments_count'] = (int) $row['appointments_count'];
            $data['last_appointment_date'] = $row['last_appointment_date'];
            return $data;
        }, $stmt->fetchAll());
    }

    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'name' => $row['name'],
            'mobile' => $row['mobile'],
            'email' => $row['email'],
            'is_active' => (bool) $row['is_active'],
            'registered_at' => $row['registered_at'],
        ];
    }
}
