<?php

declare(strict_types=1);

require_once __DIR__ . '/SchemaManager.php';

function password_resets_table_sql(): string
{
    return 'CREATE TABLE IF NOT EXISTS password_resets (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        email VARCHAR(190) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        requested_ip VARCHAR(45) NULL,
        requested_user_agent VARCHAR(255) NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY password_resets_token_hash_unique (token_hash),
        KEY password_resets_user_created_index (user_id, created_at),
        KEY password_resets_expires_at_index (expires_at),
        CONSTRAINT password_resets_user_id_foreign
            FOREIGN KEY (user_id) REFERENCES users (id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
}

function password_resets_probe_sql(): string
{
    return 'SELECT id, user_id, email, token_hash, requested_ip, requested_user_agent, expires_at, used_at, created_at
            FROM password_resets
            WHERE 1 = 0';
}

function ensure_password_resets_table(PDO $pdo): void
{
    SchemaManager::ensureTable(
        $pdo,
        'password_resets',
        password_resets_probe_sql(),
        password_resets_table_sql()
    );
}

function password_reset_has_recent_request(PDO $pdo, int $userId, int $cooldownSeconds = 120): bool
{
    $statement = $pdo->prepare(
        'SELECT id
         FROM password_resets
         WHERE user_id = :user_id
           AND created_at >= :cooldown_since
         ORDER BY id DESC
         LIMIT 1'
    );
    $statement->execute([
        'user_id' => $userId,
        'cooldown_since' => gmdate('Y-m-d H:i:s', time() - $cooldownSeconds),
    ]);

    return (bool) $statement->fetch();
}

function create_password_reset_token(
    PDO $pdo,
    int $userId,
    string $email,
    int $expiresMinutes,
    ?string $requestedIp,
    ?string $requestedUserAgent
): string {
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $now = gmdate('Y-m-d H:i:s');
    $expiresAt = gmdate('Y-m-d H:i:s', time() + ($expiresMinutes * 60));

    $pdo->beginTransaction();

    try {
        $invalidate = $pdo->prepare(
            'UPDATE password_resets
             SET used_at = :used_at
             WHERE user_id = :user_id
               AND used_at IS NULL'
        );
        $invalidate->execute([
            'user_id' => $userId,
            'used_at' => $now,
        ]);

        $insert = $pdo->prepare(
            'INSERT INTO password_resets (
                user_id,
                email,
                token_hash,
                requested_ip,
                requested_user_agent,
                expires_at
            ) VALUES (
                :user_id,
                :email,
                :token_hash,
                :requested_ip,
                :requested_user_agent,
                :expires_at
            )'
        );
        $insert->execute([
            'user_id' => $userId,
            'email' => $email,
            'token_hash' => $tokenHash,
            'requested_ip' => $requestedIp,
            'requested_user_agent' => $requestedUserAgent,
            'expires_at' => $expiresAt,
        ]);

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return $token;
}

function consume_password_reset_token(PDO $pdo, string $token, string $newPasswordHash): ?array
{
    $tokenHash = hash('sha256', $token);
    $now = gmdate('Y-m-d H:i:s');

    $pdo->beginTransaction();

    try {
        $statement = $pdo->prepare(
            'SELECT
                password_resets.id AS reset_id,
                password_resets.user_id,
                users.name,
                users.email
             FROM password_resets
             INNER JOIN users ON users.id = password_resets.user_id
             WHERE password_resets.token_hash = :token_hash
               AND password_resets.used_at IS NULL
               AND password_resets.expires_at >= :now
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute([
            'token_hash' => $tokenHash,
            'now' => $now,
        ]);
        $reset = $statement->fetch();

        if (!$reset) {
            $pdo->rollBack();
            return null;
        }

        // Consome o token de forma atômica antes de alterar a senha (proteção contra corrida TOCTOU).
        $claim = $pdo->prepare(
            'UPDATE password_resets
             SET used_at = :used_at
             WHERE id = :reset_id
               AND used_at IS NULL
               AND expires_at >= :now'
        );
        $claim->execute([
            'used_at' => $now,
            'reset_id' => (int) $reset['reset_id'],
            'now' => $now,
        ]);

        if ($claim->rowCount() !== 1) {
            $pdo->rollBack();
            return null;
        }

        $updateUser = $pdo->prepare(
            'UPDATE users
             SET password_hash = :password_hash,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :user_id'
        );
        $updateUser->execute([
            'password_hash' => $newPasswordHash,
            'user_id' => (int) $reset['user_id'],
        ]);

        $invalidateOthers = $pdo->prepare(
            'UPDATE password_resets
             SET used_at = :used_at
             WHERE user_id = :user_id
               AND used_at IS NULL'
        );
        $invalidateOthers->execute([
            'user_id' => (int) $reset['user_id'],
            'used_at' => $now,
        ]);

        $pdo->commit();

        return $reset;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
