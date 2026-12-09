<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/LofiRatingStorage.php';

require_method(['GET', 'POST']);

if (request_method() === 'GET') {
    try {
        $pdo = Database::connection();
        ensure_lofi_video_ratings_table($pdo);

        json_response([
            'ok' => true,
            'ratings' => lofi_video_rating_summaries($pdo, lofi_rating_session_key()),
        ]);
    } catch (Throwable $exception) {
        log_backend_exception($exception, 'lofi_ratings_list_failed');
        json_response([
            'ok' => false,
            'message' => safe_database_error_message(
                $exception,
                'Não foi possível carregar as avaliações agora.'
            ),
        ], 500);
    }
}

require_csrf();

$data = request_json();
$videoId = clean_text($data['videoId'] ?? '', 32);
$rating = parse_bounded_int($data['rating'] ?? 0, 0, 0, 10);
$clientIp = client_ip() ?? 'unknown';
$sessionKey = lofi_rating_session_key();
$errors = [];

if (honeypot_triggered($data)) {
    json_response([
        'ok' => false,
        'message' => 'Não foi possível registrar a avaliação informada.',
    ], 422);
}

apply_rate_limit(
    'lofi-rating-ip',
    $clientIp,
    80,
    600,
    'Você avaliou muitos vídeos em pouco tempo. Aguarde alguns instantes antes de tentar novamente.'
);

apply_rate_limit(
    'lofi-rating-session',
    $sessionKey,
    80,
    600,
    'Você avaliou muitos vídeos em pouco tempo. Aguarde alguns instantes antes de tentar novamente.'
);

if (!in_array($videoId, lofi_allowed_video_ids(), true)) {
    $errors['videoId'] = 'Vídeo inválido.';
}

if ($rating < 1 || $rating > 5) {
    $errors['rating'] = 'Escolha uma nota de 1 a 5 estrelas.';
}

if ($errors) {
    json_response([
        'ok' => false,
        'message' => 'Revise a avaliação informada.',
        'errors' => $errors,
    ], 422);
}

try {
    $pdo = Database::connection();
    ensure_lofi_video_ratings_table($pdo);

    $summary = upsert_lofi_video_rating($pdo, $videoId, $sessionKey, $rating);

    json_response([
        'ok' => true,
        'message' => 'Avaliação salva.',
        'rating' => $summary,
    ], 201);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'lofi_rating_save_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Não foi possível salvar a avaliação agora.'
        ),
    ], 500);
}
