<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/UserStorage.php';
require dirname(__DIR__) . '/app/Mailer.php';
require dirname(__DIR__) . '/app/PasswordResetStorage.php';

require_post();
require_csrf();

$data = request_json();
$email = normalize_email($data['email'] ?? '');
$requestStartedAt = microtime(true);
$clientIp = client_ip() ?? 'unknown';
$genericMessage = 'Se este e-mail estiver cadastrado, enviaremos um link seguro para redefinir sua senha.';

if (honeypot_triggered($data)) {
    json_response([
        'ok' => true,
        'message' => $genericMessage,
    ]);
}

apply_rate_limit(
    'password-reset-ip',
    $clientIp,
    6,
    1800,
    'Muitas solicitações de redefinição. Aguarde alguns minutos antes de tentar novamente.'
);

if ($email !== '') {
    apply_rate_limit(
        'password-reset-email',
        $email,
        4,
        1800,
        'Este endereço recebeu muitas solicitações recentes. Aguarde alguns minutos antes de tentar novamente.'
    );
}

if (!is_valid_email($email)) {
    json_response([
        'ok' => false,
        'message' => 'Informe um e-mail válido para receber as instruções.',
        'errors' => [
            'reset_email' => 'Informe um e-mail válido.',
        ],
    ], 422);
}

$expiresMinutes = 30;

try {
    $pdo = Database::connection();
    $user = find_user_by_email($pdo, $email);

    if ($user !== null) {
        ensure_password_resets_table($pdo);
        $userId = (int) $user['id'];

        if (!password_reset_has_recent_request($pdo, $userId, 120)) {
            $token = create_password_reset_token(
                $pdo,
                $userId,
                (string) $user['email'],
                $expiresMinutes,
                client_ip(),
                client_user_agent()
            );

            $resetUrl = build_site_url('/resetar-senha?token=' . rawurlencode($token));
            $emailContent = password_reset_email($user, $resetUrl, $expiresMinutes);

            if (!send_html_mail((string) $user['email'], $emailContent['subject'], $emailContent['html'], $emailContent['text'])) {
                log_backend_event('error', 'password_reset_mail_failed', ['user_id' => $userId]);
            }
        }
    }

    $elapsed = microtime(true) - $requestStartedAt;
    if ($elapsed < 0.35) {
        usleep((int) ((0.35 - $elapsed) * 1000000));
    }

    json_response([
        'ok' => true,
        'message' => $genericMessage,
    ]);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'password_reset_request_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Não foi possível iniciar a redefinição agora. Tente novamente em instantes.'
        ),
    ], 500);
}
