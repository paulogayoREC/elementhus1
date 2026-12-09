<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/ArticleCommentStorage.php';

require_method(['GET', 'POST']);

if (request_method() === 'GET') {
    $contentSlug = clean_text($_GET['content'] ?? '', 120);

    if ($contentSlug === '') {
        json_response([
            'ok' => false,
            'message' => 'Conteúdo não informado.',
        ], 422);
    }

    if (!is_valid_slug($contentSlug)) {
        json_response([
            'ok' => false,
            'message' => 'Identificador do conteúdo inválido.',
        ], 422);
    }

    try {
        $pdo = Database::connection();
        ensure_article_comments_table($pdo);

        $limit = parse_bounded_int($_GET['limit'] ?? 5, 5, 1, 20);
        $comments = fetch_published_article_comments($pdo, $contentSlug, $limit);

        json_response([
            'ok' => true,
            'comments' => $comments,
        ]);
    } catch (Throwable $exception) {
        log_backend_exception($exception, 'article_comments_list_failed');
        json_response([
            'ok' => false,
            'message' => safe_database_error_message(
                $exception,
                'Não foi possível carregar os comentários deste conteúdo agora.'
            ),
        ], 500);
    }
}

require_csrf();

$data = request_json();
$contentSlug = clean_text($data['contentSlug'] ?? '', 120);
$pageSlug = clean_text($data['pageSlug'] ?? '', 120);
$contentTitle = clean_text($data['contentTitle'] ?? '', 190);
$name = clean_text($data['name'] ?? '', 48);
$message = clean_text($data['message'] ?? '', 500);
$clientIp = client_ip();
$rateLimitKey = $clientIp ?? ('session:' . session_id());
$errors = [];

if (honeypot_triggered($data)) {
    json_response([
        'ok' => false,
        'message' => 'Não foi possível publicar o comentário informado.',
    ], 422);
}

apply_rate_limit(
    'article-comment-ip',
    $rateLimitKey,
    10,
    600,
    'Você enviou comentários demais em pouco tempo. Aguarde alguns instantes antes de tentar novamente.'
);

if ($contentSlug === '') {
    $errors['contentSlug'] = 'Conteúdo não informado.';
} elseif (!is_valid_slug($contentSlug)) {
    $errors['contentSlug'] = 'Identificador do conteúdo inválido.';
}

if ($pageSlug === '') {
    $errors['pageSlug'] = 'Página não informada.';
} elseif (!is_valid_slug($pageSlug)) {
    $errors['pageSlug'] = 'Identificador da página inválido.';
}

if ($contentTitle === '') {
    $errors['contentTitle'] = 'Título do conteúdo não informado.';
}

if ($name === '' || text_length($name) < 2) {
    $errors['name'] = 'Informe seu nome.';
}

if ($message === '' || text_length($message) < 3) {
    $errors['message'] = 'Escreva uma mensagem com pelo menos 3 caracteres.';
}

if ($errors) {
    json_response([
        'ok' => false,
        'message' => 'Revise os campos do comentário.',
        'errors' => $errors,
    ], 422);
}

try {
    $pdo = Database::connection();
    ensure_article_comments_table($pdo);

    if ($clientIp !== null && count_recent_article_comments($pdo, $clientIp, $contentSlug, 120) >= 3) {
        json_response([
            'ok' => false,
            'message' => 'Aguarde alguns instantes antes de publicar outro comentário neste conteúdo.',
        ], 429);
    }

    $comment = create_article_comment(
        $pdo,
        $contentSlug,
        $pageSlug,
        $contentTitle,
        isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null,
        $name,
        $message,
        $clientIp,
        client_user_agent()
    );

    json_response([
        'ok' => true,
        'message' => 'Comentário publicado neste conteúdo.',
        'comment' => $comment,
    ], 201);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'article_comment_create_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Não foi possível publicar o comentário neste conteúdo agora.'
        ),
    ], 500);
}
