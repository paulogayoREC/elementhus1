<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/Mailer.php';
require dirname(__DIR__) . '/app/PasswordResetStorage.php';

require_post();
require_csrf();

$data = request_json();
$token = trim((string) ($data['token'] ?? ''));
$password = (string) ($data['password'] ?? '');
$passwordConfirmation = (string) ($data['password_confirmation'] ?? '');
$clientIp = client_ip() ?? 'unknown';

$errors = [];

if (honeypot_triggered($data)) {
    json_response([
        'ok' => false,
        'message' => 'Não foi possível processar a redefinição enviada.',
    ], 422);
}

apply_rate_limit(
    'password-reset-submit-ip',
    $clientIp,
    8,
    1800,
    'Muitas tentativas de redefinição. Aguarde alguns minutos antes de tentar novamente.'
);

if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    $errors['token'] = 'Link de redefinição inválido ou expirado.';
}

if (!password_is_strong($password)) {
    $errors['password'] = 'Use entre 8 e 128 caracteres, com maiúscula, minúscula e número.';
}

if ($password !== $passwordConfirmation) {
    $errors['password_confirmation'] = 'A confirmação precisa ser igual à nova senha.';
}

if ($errors) {
    json_response([
        'ok' => false,
        'message' => 'Revise os campos destacados.',
        'errors' => $errors,
    ], 422);
}

try {
    $pdo = Database::connection();
    ensure_password_resets_table($pdo);

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $reset = consume_password_reset_token($pdo, $token, $passwordHash);

    if ($reset === null) {
        json_response([
            'ok' => false,
            'message' => 'Este link de redefinição é inválido, expirou ou já foi usado.',
            'errors' => [
                'token' => 'Solicite um novo link de redefinição.',
            ],
        ], 410);
    }

    $resetUserId = (int) $reset['user_id'];
    if (isset($_SESSION['user']['id']) && (int) $_SESSION['user']['id'] === $resetUserId) {
        clear_authenticated_session();
    }

    $emailContent = password_changed_email($reset);
    if (!send_html_mail((string) $reset['email'], $emailContent['subject'], $emailContent['html'], $emailContent['text'])) {
        log_backend_event('error', 'password_changed_mail_failed', ['user_id' => $resetUserId]);
    }

    json_response([
        'ok' => true,
        'message' => 'Senha alterada com segurança. Entre novamente usando sua nova senha.',
        'csrfToken' => csrf_token(),
    ]);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'password_reset_submit_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Não foi possível redefinir sua senha agora. Tente novamente em instantes.'
        ),
    ], 500);
}
