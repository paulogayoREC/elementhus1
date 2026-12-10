<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/UserStorage.php';
require dirname(__DIR__) . '/app/AnalyticsStorage.php';
require dirname(__DIR__) . '/app/CommentStorage.php';
require dirname(__DIR__) . '/app/ArticleCommentStorage.php';
require dirname(__DIR__) . '/app/LofiRatingStorage.php';
require dirname(__DIR__) . '/app/PasswordResetStorage.php';

require_method(['GET', 'POST']);

$clientIp = client_ip() ?? 'unknown';
apply_rate_limit(
    'admin-settings-ip',
    $clientIp,
    40,
    300,
    'Muitas alterações de configuração em pouco tempo. Aguarde alguns instantes.'
);

try {
    $pdo = Database::connection();
    $admin = require_admin_user($pdo);

    if (request_method() === 'POST') {
        require_csrf();
        $data = request_json();
        $action = strtolower(clean_text($data['action'] ?? '', 32));

        if ($action === 'toggle_maintenance') {
            $enabled = bool_from_input($data['enabled'] ?? false);
            $flagPath = maintenance_flag_path();

            if ($enabled) {
                $written = @file_put_contents(
                    $flagPath,
                    'maintenance enabled by admin at ' . gmdate('Y-m-d\TH:i:s\Z') . "\n"
                );
                if ($written === false) {
                    json_response([
                        'ok' => false,
                        'message' => 'Não foi possível ativar o modo de manutenção (permissão de escrita).',
                    ], 500);
                }
            } elseif (is_file($flagPath) && !@unlink($flagPath)) {
                json_response([
                    'ok' => false,
                    'message' => 'Não foi possível desativar o modo de manutenção (permissão de escrita).',
                ], 500);
            }

            log_backend_event('warning', 'admin_maintenance_toggled', [
                'actor_id' => (int) $admin['id'],
                'enabled' => $enabled,
            ]);

            json_response([
                'ok' => true,
                'message' => $enabled
                    ? 'Modo de manutenção ativado. Rotas públicas exibirão manutencao.html (503).'
                    : 'Modo de manutenção desativado. Site voltou ao ar normalmente.',
                'maintenanceEnabled' => is_maintenance_mode_enabled(),
            ]);
        }

        json_response([
            'ok' => false,
            'message' => 'Ação de configuração não reconhecida.',
        ], 422);
    }

    $legal = legal_config();
    $tables = [
        'users' => SchemaManager::tableExists($pdo, users_probe_sql()),
        'password_resets' => SchemaManager::tableExists($pdo, password_resets_probe_sql()),
        'community_comments' => SchemaManager::tableExists($pdo, community_comments_probe_sql()),
        'article_comments' => SchemaManager::tableExists($pdo, article_comments_probe_sql()),
        'lofi_video_ratings' => SchemaManager::tableExists($pdo, lofi_video_ratings_probe_sql()),
        'site_pageviews' => SchemaManager::tableExists($pdo, site_pageviews_probe_sql()),
    ];

    json_response([
        'ok' => true,
        'settings' => [
            'siteName' => (string) ($legal['site_name'] ?? 'Encontre Aqui Tech'),
            'domain' => site_domain(),
            'responsibleName' => (string) ($legal['responsible_name'] ?? ''),
            'contactEmail' => (string) ($legal['contact_email'] ?? ''),
            'privacyEmail' => (string) ($legal['privacy_email'] ?? ''),
            'termsVersion' => (string) ($legal['terms_version'] ?? ''),
            'privacyVersion' => (string) ($legal['privacy_version'] ?? ''),
            'effectiveDate' => (string) ($legal['effective_date'] ?? ''),
            'maintenanceEnabled' => is_maintenance_mode_enabled(),
            'phpVersion' => PHP_VERSION,
            'primaryAdmins' => primary_admin_emails(),
            'tables' => $tables,
        ],
    ]);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'admin_settings_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Não foi possível carregar as configurações do site agora.'
        ),
    ], 500);
}
