<?php

declare(strict_types=1);

final class DoctorModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function all(array $filters = [], bool $includeInactive = false): array
    {
        $conditions = [];
        $params = [];

        if (!$includeInactive) {
            $conditions[] = 'd.is_active = 1 AND u.is_active = 1 AND c.is_active = 1';
        }

        if (isset($filters['clinic_id']) && $filters['clinic_id'] !== '') {
            $conditions[] = 'd.clinic_id = :clinic_id';
            $params[':clinic_id'] = (int) $filters['clinic_id'];
        }

        if (isset($filters['specialty']) && trim((string) $filters['specialty']) !== '') {
            $conditions[] = 'd.specialty LIKE :specialty';
            $params[':specialty'] = '%' . trim((string) $filters['specialty']) . '%';
        }

        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $term = '%' . trim((string) $filters['search']) . '%';
            $conditions[] = '(u.name LIKE :search_name OR d.specialty LIKE :search_specialty OR c.name LIKE :search_clinic)';
            $params[':search_name'] = $term;
            $params[':search_specialty'] = $term;
            $params[':search_clinic'] = $term;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "SELECT d.id, d.user_id, d.clinic_id, d.specialty, d.medical_license_number,
                       d.profile_image, d.biography, d.work_experience, d.is_active,
                       d.created_at, d.updated_at,
                       u.name, u.mobile, u.email,
                       c.name AS clinic_name, c.address AS clinic_address, c.phone AS clinic_phone, c.is_active AS clinic_is_active
                FROM doctors d
                INNER JOIN users u ON u.id = d.user_id
                INNER JOIN clinics c ON c.id = d.clinic_id
                {$where}
                ORDER BY d.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map([$this, 'format'], $stmt->fetchAll());
    }

    public function findById(int $id, bool $onlyActive = false): ?array
    {
        $extra = $onlyActive ? 'AND d.is_active = 1 AND u.is_active = 1 AND c.is_active = 1' : '';
        $sql = "SELECT d.id, d.user_id, d.clinic_id, d.specialty, d.medical_license_number,
                       d.profile_image, d.biography, d.work_experience, d.is_active,
                       d.created_at, d.updated_at,
                       u.name, u.mobile, u.email, u.is_active AS user_is_active,
                       c.name AS clinic_name, c.address AS clinic_address, c.phone AS clinic_phone, c.is_active AS clinic_is_active
                FROM doctors d
                INNER JOIN users u ON u.id = d.user_id
                INNER JOIN clinics c ON c.id = d.clinic_id
                WHERE d.id = :id {$extra}
                LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $this->format($row) : null;
    }

    public function findByUserId(int $userId): ?array
    {
        $sql = "SELECT d.id, d.user_id, d.clinic_id, d.specialty, d.medical_license_number,
                       d.profile_image, d.biography, d.work_experience, d.is_active,
                       d.created_at, d.updated_at,
                       u.name, u.mobile, u.email, u.is_active AS user_is_active,
                       c.name AS clinic_name, c.address AS clinic_address, c.phone AS clinic_phone, c.is_active AS clinic_is_active
                FROM doctors d
                INNER JOIN users u ON u.id = d.user_id
                INNER JOIN clinics c ON c.id = d.clinic_id
                WHERE d.user_id = :user_id
                LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $this->format($row) : null;
    }

    public function licenseExists(string $licenseNumber, ?int $excludeDoctorId = null): bool
    {
        if ($excludeDoctorId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM doctors WHERE medical_license_number = :license AND is_active = 1 AND id <> :exclude_id LIMIT 1'
            );
            $stmt->execute([':license' => $licenseNumber, ':exclude_id' => $excludeDoctorId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM doctors WHERE medical_license_number = :license AND is_active = 1 LIMIT 1'
            );
            $stmt->execute([':license' => $licenseNumber]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO doctors (user_id, clinic_id, specialty, medical_license_number, profile_image, biography, work_experience, is_active)
             VALUES (:user_id, :clinic_id, :specialty, :medical_license_number, :profile_image, :biography, :work_experience, :is_active)'
        );
        $stmt->execute([
            ':user_id' => $data['user_id'],
            ':clinic_id' => $data['clinic_id'],
            ':specialty' => $data['specialty'],
            ':medical_license_number' => $data['medical_license_number'],
            ':profile_image' => $data['profile_image'] ?? null,
            ':biography' => $data['biography'] ?? null,
            ':work_experience' => $data['work_experience'] ?? null,
            ':is_active' => isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $fields): bool
    {
        $allowed = ['clinic_id', 'specialty', 'medical_license_number', 'profile_image', 'biography', 'work_experience', 'is_active'];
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

        $sql = 'UPDATE doctors SET ' . implode(', ', $sets) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare('UPDATE doctors SET is_active = :is_active WHERE id = :id');
        return $stmt->execute([':is_active' => (int) $isActive, ':id' => $id]);
    }

    private function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'name' => $row['name'],
            'mobile' => $row['mobile'],
            'email' => $row['email'],
            'specialty' => $row['specialty'],
            'medical_license_number' => $row['medical_license_number'],
            'profile_image' => $row['profile_image'],
            'biography' => $row['biography'],
            'work_experience' => $row['work_experience'],
            'is_active' => (bool) $row['is_active'],
            'clinic_id' => (int) $row['clinic_id'],
            'clinic' => [
                'id' => (int) $row['clinic_id'],
                'name' => $row['clinic_name'],
                'address' => $row['clinic_address'],
                'phone' => $row['clinic_phone'],
                'is_active' => (bool) $row['clinic_is_active'],
            ],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
