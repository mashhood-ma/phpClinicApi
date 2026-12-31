<?php

declare(strict_types=1);

final class UserModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, mobile, email, role, is_active, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByIdWithPassword(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, mobile, email, password_hash, role, is_active, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByMobileWithPassword(string $mobile): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, mobile, email, password_hash, role, is_active, created_at, updated_at
             FROM users
             WHERE mobile = :mobile
             ORDER BY is_active DESC, id DESC
             LIMIT 1'
        );
        $stmt->execute([':mobile' => $mobile]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByEmailWithPassword(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, mobile, email, password_hash, role, is_active, created_at, updated_at
             FROM users
             WHERE email = :email
             ORDER BY is_active DESC, id DESC
             LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function mobileExists(string $mobile, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM users WHERE mobile = :mobile AND is_active = 1 AND id <> :exclude_id LIMIT 1'
            );
            $stmt->execute([':mobile' => $mobile, ':exclude_id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM users WHERE mobile = :mobile AND is_active = 1 LIMIT 1'
            );
            $stmt->execute([':mobile' => $mobile]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function emailExists(string $email, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM users WHERE email = :email AND is_active = 1 AND id <> :exclude_id LIMIT 1'
            );
            $stmt->execute([':email' => $email, ':exclude_id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM users WHERE email = :email AND is_active = 1 LIMIT 1'
            );
            $stmt->execute([':email' => $email]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, mobile, email, password_hash, role, is_active)
             VALUES (:name, :mobile, :email, :password_hash, :role, :is_active)'
        );
        $stmt->execute([
            ':name' => $data['name'],
            ':mobile' => $data['mobile'],
            ':email' => $data['email'] ?? null,
            ':password_hash' => $data['password_hash'],
            ':role' => $data['role'],
            ':is_active' => isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $fields): bool
    {
        $allowed = ['name', 'mobile', 'email', 'password_hash', 'is_active'];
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

        $sql = 'UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = :is_active WHERE id = :id');
        return $stmt->execute([':is_active' => (int) $isActive, ':id' => $id]);
    }
}
