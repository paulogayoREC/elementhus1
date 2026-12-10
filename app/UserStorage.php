<?php

declare(strict_types=1);

require_once __DIR__ . '/Config.php';

function users_probe_sql(): string
{
    return 'SELECT id, name, email, password_hash, terms_accepted, terms_accepted_at, terms_version, privacy_version, terms_accepted_ip, terms_accepted_user_agent, created_at, updated_at
            FROM users
            WHERE 1 = 0';
}

function ensure_user_admin_columns(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    try {
        $pdo->query('SELECT id, role, status, last_login_at FROM users WHERE 1 = 0');
    } catch (PDOException $exception) {
        $columns = [];
        try {
            $stmt = $pdo->query('SHOW COLUMNS FROM users');
            foreach ($stmt->fetchAll() as $col) {
                $columns[strtolower((string) ($col['Field'] ?? ''))] = true;
            }
        } catch (Throwable $inner) {
            throw $exception;
        }

        if (empty($columns['role'])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN role VARCHAR(24) NOT NULL DEFAULT 'user' AFTER password_hash");
        }
        if (empty($columns['status'])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN status VARCHAR(24) NOT NULL DEFAULT 'active' AFTER role");
        }
        if (empty($columns['last_login_at'])) {
            $pdo->exec('ALTER TABLE users ADD COLUMN last_login_at DATETIME NULL AFTER terms_accepted_user_agent');
        }
    }

    promote_primary_admins($pdo);
    $checked = true;
}

function promote_primary_admins(PDO $pdo): void
{
    foreach (primary_admin_emails() as $adminEmail) {
        $statement = $pdo->prepare(
            "UPDATE users
             SET role = 'admin',
                 status = 'active'
             WHERE LOWER(email) = :email
               AND (role <> 'admin' OR status <> 'active')"
        );
        $statement->execute(['email' => $adminEmail]);
    }
}

function find_user_by_email(PDO $pdo, string $email): ?array
{
    ensure_user_admin_columns($pdo);

    $statement = $pdo->prepare(
        'SELECT id, name, email, password_hash, role, status, last_login_at
         FROM users
         WHERE email = :email
         LIMIT 1'
    );
    $statement->execute(['email' => $email]);
    $user = $statement->fetch();

    return is_array($user) ? $user : null;
}

function find_user_by_id(PDO $pdo, int $userId): ?array
{
    ensure_user_admin_columns($pdo);

    $statement = $pdo->prepare(
        'SELECT id, name, email, role, status, terms_version, privacy_version, terms_accepted_at, last_login_at, created_at
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $userId]);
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

function touch_user_last_login(PDO $pdo, int $userId): void
{
    ensure_user_admin_columns($pdo);

    $statement = $pdo->prepare(
        'UPDATE users
         SET last_login_at = :last_login_at
         WHERE id = :id'
    );
    $statement->execute([
        'last_login_at' => gmdate('Y-m-d H:i:s'),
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
    ensure_user_admin_columns($pdo);

    $role = is_primary_admin_email($email) ? 'admin' : 'user';
    $now = gmdate('Y-m-d H:i:s');

    $insert = $pdo->prepare(
        'INSERT INTO users (
            name,
            email,
            password_hash,
            role,
            status,
            terms_accepted,
            terms_accepted_at,
            terms_version,
            privacy_version,
            terms_accepted_ip,
            terms_accepted_user_agent,
            last_login_at
        ) VALUES (
            :name,
            :email,
            :password_hash,
            :role,
            :status,
            :terms_accepted,
            :terms_accepted_at,
            :terms_version,
            :privacy_version,
            :terms_accepted_ip,
            :terms_accepted_user_agent,
            :last_login_at
        )'
    );
    $insert->execute([
        'name' => $name,
        'email' => $email,
        'password_hash' => $passwordHash,
        'role' => $role,
        'status' => 'active',
        'terms_accepted' => $termsAccepted ? 1 : 0,
        'terms_accepted_at' => $now,
        'terms_version' => $termsVersion,
        'privacy_version' => $privacyVersion,
        'terms_accepted_ip' => $acceptedIp,
        'terms_accepted_user_agent' => $acceptedUserAgent,
        'last_login_at' => $now,
    ]);

    return [
        'id' => (int) $pdo->lastInsertId(),
        'name' => $name,
        'email' => $email,
        'role' => $role,
        'status' => 'active',
    ];
}

function admin_user_payload(array $row): array
{
    $email = (string) ($row['email'] ?? '');
    $isPrimary = is_primary_admin_email($email);
    $role = $isPrimary ? 'admin' : (strtolower((string) ($row['role'] ?? 'user')) === 'admin' ? 'admin' : 'user');
    $status = strtolower((string) ($row['status'] ?? 'active')) === 'suspended' ? 'suspended' : 'active';

    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'email' => $email,
        'role' => $role,
        'status' => $status,
        'isPrimaryAdmin' => $isPrimary,
        'termsVersion' => (string) ($row['terms_version'] ?? ''),
        'termsAcceptedAt' => $row['terms_accepted_at'] !== null ? (string) $row['terms_accepted_at'] : null,
        'lastLoginAt' => $row['last_login_at'] !== null ? (string) $row['last_login_at'] : null,
        'createdAt' => (string) ($row['created_at'] ?? ''),
        'commentsCount' => (int) ($row['comments_count'] ?? 0),
    ];
}

function list_admin_users(
    PDO $pdo,
    string $search = '',
    string $roleFilter = 'all',
    string $statusFilter = 'all',
    int $page = 1,
    int $perPage = 12
): array {
    ensure_user_admin_columns($pdo);

    $where = [];
    $params = [];

    if ($search !== '') {
        $where[] = '(u.name LIKE :search_name OR u.email LIKE :search_email)';
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
        $params[':search_name'] = $like;
        $params[':search_email'] = $like;
    }

    if (in_array($roleFilter, ['admin', 'user'], true)) {
        $where[] = 'u.role = :role';
        $params[':role'] = $roleFilter;
    }

    if (in_array($statusFilter, ['active', 'suspended'], true)) {
        $where[] = 'u.status = :status';
        $params[':status'] = $statusFilter;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $pdo->prepare('SELECT COUNT(*) AS total FROM users u ' . $whereSql);
    foreach ($params as $key => $value) {
        $countStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $countStmt->execute();
    $total = (int) ($countStmt->fetch()['total'] ?? 0);

    $totalPages = max(1, (int) ceil($total / $perPage));
    $safePage = max(1, min($totalPages, $page));
    $offset = ($safePage - 1) * $perPage;

    $summaryRow = $pdo->query(
        "SELECT
            COUNT(*) AS total_all,
            SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admins_count,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
            SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) AS suspended_count
         FROM users"
    )->fetch() ?: [];

    $hasCommunityComments = SchemaManager::tableExists($pdo, 'SELECT id FROM community_comments WHERE 1 = 0');
    $hasArticleComments = SchemaManager::tableExists($pdo, 'SELECT id FROM article_comments WHERE 1 = 0');

    $commentCountExprParts = [];
    if ($hasCommunityComments) {
        $commentCountExprParts[] = '(SELECT COUNT(*) FROM community_comments cc WHERE cc.user_id = u.id)';
    }
    if ($hasArticleComments) {
        $commentCountExprParts[] = '(SELECT COUNT(*) FROM article_comments ac WHERE ac.user_id = u.id)';
    }
    $commentCountExpr = $commentCountExprParts ? implode(' + ', $commentCountExprParts) : '0';

    $listStmt = $pdo->prepare(
        "SELECT
            u.id,
            u.name,
            u.email,
            u.role,
            u.status,
            u.terms_version,
            u.terms_accepted_at,
            u.last_login_at,
            u.created_at,
            ({$commentCountExpr}) AS comments_count
         FROM users u
         {$whereSql}
         ORDER BY
            CASE WHEN u.role = 'admin' THEN 0 ELSE 1 END ASC,
            u.created_at DESC,
            u.id DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $key => $value) {
        $listStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();

    $items = array_map('admin_user_payload', $listStmt->fetchAll());

    return [
        'users' => $items,
        'pagination' => [
            'page' => $safePage,
            'perPage' => $perPage,
            'total' => $total,
            'totalPages' => $totalPages,
        ],
        'summary' => [
            'total' => (int) ($summaryRow['total_all'] ?? 0),
            'admins' => (int) ($summaryRow['admins_count'] ?? 0),
            'active' => (int) ($summaryRow['active_count'] ?? 0),
            'suspended' => (int) ($summaryRow['suspended_count'] ?? 0),
        ],
    ];
}

function update_user_role(PDO $pdo, int $userId, string $role): void
{
    ensure_user_admin_columns($pdo);

    $statement = $pdo->prepare(
        'UPDATE users
         SET role = :role,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $statement->execute([
        'role' => $role === 'admin' ? 'admin' : 'user',
        'id' => $userId,
    ]);
}

function update_user_status(PDO $pdo, int $userId, string $status): void
{
    ensure_user_admin_columns($pdo);

    $statement = $pdo->prepare(
        'UPDATE users
         SET status = :status,
             updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $statement->execute([
        'status' => $status === 'suspended' ? 'suspended' : 'active',
        'id' => $userId,
    ]);
}

function delete_user_account(PDO $pdo, int $userId): bool
{
    $statement = $pdo->prepare('DELETE FROM users WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $userId]);
    return $statement->rowCount() === 1;
}
