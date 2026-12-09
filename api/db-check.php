<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/UserStorage.php';
require dirname(__DIR__) . '/app/CommentStorage.php';
require dirname(__DIR__) . '/app/ArticleCommentStorage.php';
require dirname(__DIR__) . '/app/LofiRatingStorage.php';
require dirname(__DIR__) . '/app/PasswordResetStorage.php';

require_method('GET');

$clientIp = client_ip() ?? 'unknown';
apply_rate_limit(
    'db-check-ip',
    $clientIp,
    30,
    300,
    'Muitas verificações em pouco tempo. Aguarde alguns instantes.'
);

function db_check_has_valid_admin_token(): bool
{
    $expected = env_value('EAT_HEALTHCHECK_TOKEN');
    if ($expected === '' || strlen($expected) < 16) {
        return false;
    }

    $provided = trim((string) ($_SERVER['HTTP_X_HEALTH_TOKEN'] ?? ''));
    return $provided !== '' && hash_equals($expected, $provided);
}

$authorizedAdmin = db_check_has_valid_admin_token();
$allowEnsureTables = $authorizedAdmin && (($_GET['ensure'] ?? '') === '1');

try {
    $pdo = Database::connection();
    $pdo->query('SELECT 1');

    $checks = [
        [
            'table' => 'users',
            'stage' => 'users_table',
            'probe' => users_probe_sql(),
            'ensure' => null,
            'error' => 'Conexão com o banco OK, mas a tabela users não foi encontrada ou está incompleta.',
        ],
        [
            'table' => 'password_resets',
            'stage' => 'password_resets_table',
            'probe' => password_resets_probe_sql(),
            'ensure' => 'ensure_password_resets_table',
            'error' => 'Conexão com o banco OK, mas a tabela password_resets não foi encontrada ou está incompleta.',
        ],
        [
            'table' => 'community_comments',
            'stage' => 'community_comments_table',
            'probe' => community_comments_probe_sql(),
            'ensure' => 'ensure_community_comments_table',
            'error' => 'Conexão com o banco OK, mas a tabela community_comments não foi encontrada ou está incompleta.',
        ],
        [
            'table' => 'article_comments',
            'stage' => 'article_comments_table',
            'probe' => article_comments_probe_sql(),
            'ensure' => 'ensure_article_comments_table',
            'error' => 'Conexão com o banco OK, mas a tabela article_comments não foi encontrada ou está incompleta.',
        ],
        [
            'table' => 'lofi_video_ratings',
            'stage' => 'lofi_video_ratings_table',
            'probe' => lofi_video_ratings_probe_sql(),
            'ensure' => 'ensure_lofi_video_ratings_table',
            'error' => 'Conexão com o banco OK, mas a tabela lofi_video_ratings não foi encontrada ou está incompleta.',
        ],
    ];

    $tableStates = [];

    foreach ($checks as $check) {
        try {
            if ($allowEnsureTables && is_callable($check['ensure'])) {
                ($check['ensure'])($pdo);
            }

            if (!SchemaManager::tableExists($pdo, $check['probe'])) {
                $payload = [
                    'ok' => false,
                    'stage' => $check['stage'],
                    'message' => $check['error'],
                ];
                if ($authorizedAdmin) {
                    $tableStates[$check['table']] = false;
                    $payload['tables'] = $tableStates;
                    $payload['requestId'] = request_id();
                }

                json_response($payload, 500);
            }

            $tableStates[$check['table']] = true;
        } catch (Throwable $exception) {
            log_backend_exception($exception, 'db_check_table_failed', ['table' => $check['table']]);
            json_response([
                'ok' => false,
                'stage' => $check['stage'],
                'message' => $check['error'],
            ], 500);
        }
    }

    $response = [
        'ok' => true,
        'stage' => 'ready',
        'message' => 'Banco conectado e tabelas users/password_resets/community_comments/article_comments/lofi_video_ratings disponíveis.',
    ];

    if ($authorizedAdmin) {
        $response['tables'] = $tableStates;
        $response['requestId'] = request_id();
    }

    json_response($response);
} catch (PDOException $exception) {
    log_backend_exception($exception, 'db_check_connection_failed');
    json_response([
        'ok' => false,
        'stage' => 'connection',
        'message' => 'Não foi possível conectar ao MySQL. Confira host, banco, usuário, senha e permissões.',
    ], 500);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'db_check_configuration_failed');
    json_response([
        'ok' => false,
        'stage' => 'configuration',
        'message' => safe_database_error_message(
            $exception,
            'Configuração indisponível. Verifique se o arquivo private/database.php está no caminho correto.'
        ),
    ], 500);
}
