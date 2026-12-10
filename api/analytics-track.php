<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/AnalyticsStorage.php';

require_post();
require_same_origin_request();

$clientIp = client_ip() ?? 'unknown';
apply_rate_limit(
    'analytics-track-ip',
    $clientIp,
    120,
    60,
    'Limite de telemetria temporariamente excedido.'
);

$data = request_json(4096);
$rawPath = clean_text($data['path'] ?? '/', 160);
$pageTitle = clean_text($data['title'] ?? '', 190);
$referrer = clean_text($data['referrer'] ?? '', 300);

try {
    $pdo = Database::connection();
    $userId = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;

    $recorded = record_site_pageview(
        $pdo,
        $rawPath !== '' ? $rawPath : '/',
        $pageTitle,
        $referrer,
        client_ip(),
        client_user_agent(),
        $userId
    );

    json_response([
        'ok' => true,
        'recorded' => $recorded,
    ], 202);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'analytics_track_failed');
    json_response([
        'ok' => false,
        'message' => 'Telemetria indisponível no momento.',
    ], 500);
}
