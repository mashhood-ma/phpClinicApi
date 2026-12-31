<?php

declare(strict_types=1);

final class TokenModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $userId, string $tokenHash, string $tokenName = 'api-token', ?string $expiresAt = null): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO personal_access_tokens (user_id, token_name, token_hash, expires_at)
             VALUES (:user_id, :token_name, :token_hash, :expires_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':token_name' => $tokenName,
            ':token_hash' => $tokenHash,
            ':expires_at' => $expiresAt,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findValidByHash(string $tokenHash): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.id AS token_id, t.user_id, t.expires_at, t.revoked_at,
                    u.id, u.name, u.mobile, u.email, u.role, u.is_active, u.created_at
             FROM personal_access_tokens t
             INNER JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = :token_hash
               AND t.revoked_at IS NULL
               AND (t.expires_at IS NULL OR t.expires_at > NOW())
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => $tokenHash]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function touchLastUsed(int $tokenId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE personal_access_tokens SET last_used_at = NOW() WHERE id = :id'
        );
        $stmt->execute([':id' => $tokenId]);
    }

    public function revokeById(int $tokenId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE personal_access_tokens SET revoked_at = NOW() WHERE id = :id AND revoked_at IS NULL'
        );
        return $stmt->execute([':id' => $tokenId]);
    }

    public function revokeAllForUser(int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE personal_access_tokens SET revoked_at = NOW() WHERE user_id = :user_id AND revoked_at IS NULL'
        );
        return $stmt->execute([':user_id' => $userId]);
    }

    public function revokeOthersForUser(int $userId, int $keepTokenId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE personal_access_tokens
             SET revoked_at = NOW()
             WHERE user_id = :user_id
               AND id <> :keep_id
               AND revoked_at IS NULL'
        );
        return $stmt->execute([':user_id' => $userId, ':keep_id' => $keepTokenId]);
    }
}
