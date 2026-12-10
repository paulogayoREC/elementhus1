<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

require_method('GET');

$sessionUser = $_SESSION['user'] ?? null;

if (is_array($sessionUser) && !empty($sessionUser['id'])) {
    try {
        require_once dirname(__DIR__) . '/app/Database.php';
        require_once dirname(__DIR__) . '/app/UserStorage.php';

        $pdo = Database::connection();
        $freshUser = find_user_by_id($pdo, (int) $sessionUser['id']);

        if ($freshUser === null) {
            clear_authenticated_session();
            $sessionUser = null;
        } elseif (
            strtolower((string) ($freshUser['status'] ?? 'active')) !== 'active'
            && !is_primary_admin_email((string) ($freshUser['email'] ?? ''))
        ) {
            clear_authenticated_session();
            $sessionUser = null;
        } else {
            $_SESSION['user'] = session_user_payload($freshUser);
            $sessionUser = $_SESSION['user'];
        }
    } catch (Throwable $exception) {
        // Mantém a sessão atual normalizada se o banco estiver temporariamente indisponível.
        $sessionUser = session_user_payload($sessionUser);
        $_SESSION['user'] = $sessionUser;
    }
}

json_response([
    'ok' => true,
    'csrfToken' => csrf_token(),
    'user' => $sessionUser,
]);
