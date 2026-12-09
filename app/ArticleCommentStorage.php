<?php

declare(strict_types=1);

require_once __DIR__ . '/SchemaManager.php';

function article_comments_table_sql(): string
{
    return "CREATE TABLE IF NOT EXISTS article_comments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        content_slug VARCHAR(120) NOT NULL,
        page_slug VARCHAR(120) NOT NULL,
        content_title VARCHAR(190) NOT NULL,
        user_id BIGINT UNSIGNED NULL,
        name VARCHAR(48) NOT NULL,
        message TEXT NOT NULL,
        status VARCHAR(24) NOT NULL DEFAULT 'published',
        submitted_ip VARCHAR(45) NULL,
        submitted_user_agent VARCHAR(255) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY article_comments_content_status_created_index (content_slug, status, created_at),
        KEY article_comments_page_created_index (page_slug, created_at),
        KEY article_comments_user_created_index (user_id, created_at),
        CONSTRAINT article_comments_user_id_foreign
            FOREIGN KEY (user_id) REFERENCES users (id)
            ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

function article_comments_probe_sql(): string
{
    return 'SELECT id, content_slug, page_slug, content_title, user_id, name, message, status, submitted_ip, submitted_user_agent, created_at, updated_at
            FROM article_comments
            WHERE 1 = 0';
}

function ensure_article_comments_table(PDO $pdo): void
{
    SchemaManager::ensureTable(
        $pdo,
        'article_comments',
        article_comments_probe_sql(),
        article_comments_table_sql()
    );
}

function public_article_comment_payload(array $comment): array
{
    return [
        'id' => (int) $comment['id'],
        'contentSlug' => (string) $comment['content_slug'],
        'name' => (string) $comment['name'],
        'message' => (string) $comment['message'],
        'createdAt' => (string) $comment['created_at'],
    ];
}

function fetch_published_article_comments(PDO $pdo, string $contentSlug, int $limit): array
{
    $statement = $pdo->prepare(
        'SELECT id, content_slug, name, message, created_at
         FROM article_comments
         WHERE content_slug = :content_slug
           AND status = :status
         ORDER BY created_at DESC, id DESC
         LIMIT :limit'
    );
    $statement->bindValue(':content_slug', $contentSlug, PDO::PARAM_STR);
    $statement->bindValue(':status', 'published', PDO::PARAM_STR);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return array_map('public_article_comment_payload', $statement->fetchAll());
}

function count_recent_article_comments(
    PDO $pdo,
    string $clientIp,
    string $contentSlug,
    int $windowSeconds = 120
): int {
    $statement = $pdo->prepare(
        'SELECT COUNT(*) AS total
         FROM article_comments
         WHERE submitted_ip = :submitted_ip
           AND content_slug = :content_slug
           AND created_at >= :since'
    );
    $statement->execute([
        'submitted_ip' => $clientIp,
        'content_slug' => $contentSlug,
        'since' => gmdate('Y-m-d H:i:s', time() - $windowSeconds),
    ]);

    return (int) ($statement->fetch()['total'] ?? 0);
}

function create_article_comment(
    PDO $pdo,
    string $contentSlug,
    string $pageSlug,
    string $contentTitle,
    ?int $userId,
    string $name,
    string $message,
    ?string $submittedIp,
    ?string $submittedUserAgent
): array {
    $insert = $pdo->prepare(
        'INSERT INTO article_comments (
            content_slug,
            page_slug,
            content_title,
            user_id,
            name,
            message,
            status,
            submitted_ip,
            submitted_user_agent
        ) VALUES (
            :content_slug,
            :page_slug,
            :content_title,
            :user_id,
            :name,
            :message,
            :status,
            :submitted_ip,
            :submitted_user_agent
        )'
    );
    $insert->execute([
        'content_slug' => $contentSlug,
        'page_slug' => $pageSlug,
        'content_title' => $contentTitle,
        'user_id' => $userId,
        'name' => $name,
        'message' => $message,
        'status' => 'published',
        'submitted_ip' => $submittedIp,
        'submitted_user_agent' => $submittedUserAgent,
    ]);

    $statement = $pdo->prepare(
        'SELECT id, content_slug, name, message, created_at
         FROM article_comments
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => (int) $pdo->lastInsertId()]);
    $comment = $statement->fetch();

    if (!$comment) {
        throw new RuntimeException('Comentário salvo, mas não foi possível reler o registro.');
    }

    return public_article_comment_payload($comment);
}
