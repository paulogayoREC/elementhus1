<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/UserStorage.php';
require dirname(__DIR__) . '/app/AnalyticsStorage.php';

require_method('GET');

$clientIp = client_ip() ?? 'unknown';
apply_rate_limit(
    'admin-analytics-ip',
    $clientIp,
    60,
    300,
    'Muitas consultas administrativas em pouco tempo. Aguarde alguns instantes.'
);

try {
    $pdo = Database::connection();
    $admin = require_admin_user($pdo);

    $days = parse_bounded_int($_GET['days'] ?? 30, 30, 7, 90);
    if (!in_array($days, [7, 30, 90], true)) {
        $days = 30;
    }

    $analytics = fetch_admin_analytics($pdo, $days);

    json_response([
        'ok' => true,
        'admin' => $admin,
        'analytics' => $analytics,
    ]);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'admin_analytics_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Não foi possível carregar os dados de analytics agora.'
        ),
    ], 500);
}
