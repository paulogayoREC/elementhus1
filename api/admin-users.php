<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/UserStorage.php';

require_method(['GET', 'POST']);

$clientIp = client_ip() ?? 'unknown';
apply_rate_limit(
    'admin-users-ip',
    $clientIp,
    60,
    300,
    'Muitas operações administrativas em pouco tempo. Aguarde alguns instantes.'
);

try {
    $pdo = Database::connection();
    $admin = require_admin_user($pdo);

    if (request_method() === 'GET') {
        $search = clean_text($_GET['q'] ?? '', 120);
        $roleFilter = strtolower(clean_text($_GET['role'] ?? 'all', 16));
        $statusFilter = strtolower(clean_text($_GET['status'] ?? 'all', 16));
        $page = parse_bounded_int($_GET['page'] ?? 1, 1, 1, 500);
        $perPage = parse_bounded_int($_GET['perPage'] ?? 12, 12, 5, 50);

        $result = list_admin_users($pdo, $search, $roleFilter, $statusFilter, $page, $perPage);

        json_response([
            'ok' => true,
            'users' => $result['users'],
            'pagination' => $result['pagination'],
            'summary' => $result['summary'],
        ]);
    }

    require_csrf();
    $data = request_json();
    $action = strtolower(clean_text($data['action'] ?? '', 32));
    $targetUserId = parse_bounded_int($data['userId'] ?? 0, 0, 0, PHP_INT_MAX);

    if ($targetUserId <= 0) {
        json_response([
            'ok' => false,
            'message' => 'Usuário inválido para esta operação.',
        ], 422);
    }

    $targetUser = find_user_by_id($pdo, $targetUserId);
    if ($targetUser === null) {
        json_response([
            'ok' => false,
            'message' => 'Usuário não encontrado.',
        ], 404);
    }

    $isSelf = (int) $targetUser['id'] === (int) $admin['id'];
    $isTargetPrimaryAdmin = is_primary_admin_email((string) ($targetUser['email'] ?? ''));

    if ($isTargetPrimaryAdmin) {
        json_response([
            'ok' => false,
            'message' => 'A conta do Administrador Principal é protegida e não pode ser alterada ou removida.',
        ], 403);
    }

    if ($isSelf) {
        json_response([
            'ok' => false,
            'message' => 'Por segurança, você não pode alterar seu próprio perfil, status ou excluir sua própria conta.',
        ], 403);
    }

    if ($action === 'update_role') {
        $nextRole = strtolower(clean_text($data['role'] ?? '', 16));
        if (!in_array($nextRole, ['admin', 'user'], true)) {
            json_response([
                'ok' => false,
                'message' => 'Perfil inválido. Use admin ou user.',
            ], 422);
        }

        update_user_role($pdo, $targetUserId, $nextRole);
        log_backend_event('info', 'admin_user_role_updated', [
            'actor_id' => (int) $admin['id'],
            'target_id' => $targetUserId,
            'role' => $nextRole,
        ]);

        $updated = find_user_by_id($pdo, $targetUserId);
        json_response([
            'ok' => true,
            'message' => $nextRole === 'admin'
                ? 'Usuário promovido para Administrador.'
                : 'Permissão administrativa removida.',
            'user' => $updated ? admin_user_payload($updated) : null,
        ]);
    }

    if ($action === 'update_status') {
        $nextStatus = strtolower(clean_text($data['status'] ?? '', 16));
        if (!in_array($nextStatus, ['active', 'suspended'], true)) {
            json_response([
                'ok' => false,
                'message' => 'Status inválido. Use active ou suspended.',
            ], 422);
        }

        update_user_status($pdo, $targetUserId, $nextStatus);
        log_backend_event('info', 'admin_user_status_updated', [
            'actor_id' => (int) $admin['id'],
            'target_id' => $targetUserId,
            'status' => $nextStatus,
        ]);

        $updated = find_user_by_id($pdo, $targetUserId);
        json_response([
            'ok' => true,
            'message' => $nextStatus === 'active'
                ? 'Conta reativada com sucesso.'
                : 'Conta suspensa com sucesso.',
            'user' => $updated ? admin_user_payload($updated) : null,
        ]);
    }

    if ($action === 'delete_user') {
        $deleted = delete_user_account($pdo, $targetUserId);
        if (!$deleted) {
            json_response([
                'ok' => false,
                'message' => 'Não foi possível excluir este usuário.',
            ], 500);
        }

        log_backend_event('warning', 'admin_user_deleted', [
            'actor_id' => (int) $admin['id'],
            'target_id' => $targetUserId,
        ]);

        json_response([
            'ok' => true,
            'message' => 'Usuário excluído permanentemente.',
            'deletedUserId' => $targetUserId,
        ]);
    }

    json_response([
        'ok' => false,
        'message' => 'Ação administrativa não reconhecida.',
    ], 422);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'admin_users_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Não foi possível processar a gestão de usuários agora.'
        ),
    ], 500);
}
