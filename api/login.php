<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/UserStorage.php';

require_post();
require_csrf();

$data = request_json();
$email = normalize_email($data['email'] ?? '');
$password = (string) ($data['password'] ?? '');
$clientIp = client_ip() ?? 'unknown';

if (honeypot_triggered($data)) {
    json_response([
        'ok' => false,
        'message' => 'Não foi possível processar o acesso informado.',
    ], 422);
}

apply_rate_limit(
    'login-ip',
    $clientIp,
    12,
    900,
    'Muitas tentativas de login. Aguarde alguns minutos antes de tentar novamente.'
);

if ($email !== '') {
    apply_rate_limit(
        'login-credential',
        $email . '|' . $clientIp,
        8,
        900,
        'Muitas tentativas de login. Aguarde alguns minutos antes de tentar novamente.'
    );
}

if (!is_valid_email($email) || $password === '') {
    json_response([
        'ok' => false,
        'message' => 'Informe e-mail e senha para entrar.',
    ], 422);
}

if (password_exceeds_login_limit($password)) {
    json_response([
        'ok' => false,
        'message' => 'Não foi possível entrar. Confira e-mail e senha ou use Esqueci minha senha.',
    ], 401);
}

try {
    $pdo = Database::connection();
    $user = find_user_by_email($pdo, $email);
    $storedHash = $user !== null ? (string) $user['password_hash'] : null;

    if (!verify_password_constant_time($password, $storedHash) || $user === null) {
        json_response([
            'ok' => false,
            'message' => 'Não foi possível entrar. Confira e-mail e senha ou use Esqueci minha senha.',
        ], 401);
    }

    if (strtolower((string) ($user['status'] ?? 'active')) !== 'active' && !is_primary_admin_email((string) $user['email'])) {
        json_response([
            'ok' => false,
            'message' => 'Esta conta está temporariamente suspensa. Entre em contato com o suporte.',
        ], 403);
    }

    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
        update_user_password_hash($pdo, (int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
    }

    touch_user_last_login($pdo, (int) $user['id']);

    $sessionUser = regenerate_authenticated_session($user);
    clear_rate_limit('login-credential', $email . '|' . $clientIp);

    json_response([
        'ok' => true,
        'message' => 'Login realizado com sucesso.',
        'csrfToken' => csrf_token(),
        'user' => $sessionUser,
    ]);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'login_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Não foi possível entrar agora. Verifique a configuração do banco.'
        ),
    ], 500);
}
