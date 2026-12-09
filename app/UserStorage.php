<?php

declare(strict_types=1);

function users_probe_sql(): string
{
    return 'SELECT id, name, email, password_hash, terms_accepted, terms_accepted_at, terms_version, privacy_version, terms_accepted_ip, terms_accepted_user_agent, created_at, updated_at
            FROM users
            WHERE 1 = 0';
}

function find_user_by_email(PDO $pdo, string $email): ?array
{
    $statement = $pdo->prepare(
        'SELECT id, name, email, password_hash
         FROM users
         WHERE email = :email
         LIMIT 1'
    );
    $statement->execute(['email' => $email]);
    $user = $statement->fetch();

    return is_array($user) ? $user : null;
}

function user_email_exists(PDO $pdo, string $email): bool
{
    $statement = $pdo->prepare(
        'SELECT id
         FROM users
         WHERE email = :email
         LIMIT 1'
    );
    $statement->execute(['email' => $email]);

    return (bool) $statement->fetch();
}

function update_user_password_hash(PDO $pdo, int $userId, string $passwordHash): void
{
    $statement = $pdo->prepare(
        'UPDATE users
         SET password_hash = :password_hash,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $statement->execute([
        'password_hash' => $passwordHash,
        'id' => $userId,
    ]);
}

function create_user_account(
    PDO $pdo,
    string $name,
    string $email,
    string $passwordHash,
    bool $termsAccepted,
    string $termsVersion,
    string $privacyVersion,
    ?string $acceptedIp,
    ?string $acceptedUserAgent
): array {
    $insert = $pdo->prepare(
        'INSERT INTO users (
            name,
            email,
            password_hash,
            terms_accepted,
            terms_accepted_at,
            terms_version,
            privacy_version,
            terms_accepted_ip,
            terms_accepted_user_agent
        ) VALUES (
            :name,
            :email,
            :password_hash,
            :terms_accepted,
            :terms_accepted_at,
            :terms_version,
            :privacy_version,
            :terms_accepted_ip,
            :terms_accepted_user_agent
        )'
    );
    $insert->execute([
        'name' => $name,
        'email' => $email,
        'password_hash' => $passwordHash,
        'terms_accepted' => $termsAccepted ? 1 : 0,
        'terms_accepted_at' => gmdate('Y-m-d H:i:s'),
        'terms_version' => $termsVersion,
        'privacy_version' => $privacyVersion,
        'terms_accepted_ip' => $acceptedIp,
        'terms_accepted_user_agent' => $acceptedUserAgent,
    ]);

    return [
        'id' => (int) $pdo->lastInsertId(),
        'name' => $name,
        'email' => $email,
    ];
}
