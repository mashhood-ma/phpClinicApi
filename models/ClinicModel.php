<?php

declare(strict_types=1);

final class ClinicModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function all(bool $includeInactive = false, ?string $search = null): array
    {
        $conditions = [];
        $params = [];

        if (!$includeInactive) {
            $conditions[] = 'c.is_active = 1';
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $conditions[] = '(c.name LIKE :search_name OR c.address LIKE :search_address)';
            $params[':search_name'] = $term;
            $params[':search_address'] = $term;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "SELECT c.id, c.name, c.address, c.phone, c.is_active, c.created_at, c.updated_at,
                       (SELECT COUNT(*) FROM doctors d WHERE d.clinic_id = c.id AND d.is_active = 1) AS active_doctors_count
                FROM clinics c
                {$where}
                ORDER BY c.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, address, phone, is_active, created_at, updated_at
             FROM clinics
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function nameExists(string $name, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM clinics WHERE name = :name AND is_active = 1 AND id <> :exclude_id LIMIT 1'
            );
            $stmt->execute([':name' => $name, ':exclude_id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM clinics WHERE name = :name AND is_active = 1 LIMIT 1'
            );
            $stmt->execute([':name' => $name]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO clinics (name, address, phone, is_active)
             VALUES (:name, :address, :phone, :is_active)'
        );
        $stmt->execute([
            ':name' => $data['name'],
            ':address' => $data['address'],
            ':phone' => $data['phone'] ?? null,
            ':is_active' => isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $fields): bool
    {
        $allowed = ['name', 'address', 'phone', 'is_active'];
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

        $sql = 'UPDATE clinics SET ' . implode(', ', $sets) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare('UPDATE clinics SET is_active = :is_active WHERE id = :id');
        return $stmt->execute([':is_active' => (int) $isActive, ':id' => $id]);
    }
}
