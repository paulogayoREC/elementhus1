<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/UserStorage.php';

require_post();
require_csrf();

$legal = legal_config();
$data = request_json();

$name = clean_text($data['name'] ?? '', 120);
$email = normalize_email($data['email'] ?? '');
$password = (string) ($data['password'] ?? '');
$passwordConfirmation = (string) ($data['password_confirmation'] ?? '');
$termsAccepted = bool_from_input($data['terms_accepted'] ?? false);
$clientIp = client_ip() ?? 'unknown';

$errors = [];

if (honeypot_triggered($data)) {
    json_response([
        'ok' => false,
        'message' => 'Não foi possível processar o cadastro informado.',
    ], 422);
}

apply_rate_limit(
    'register-ip',
    $clientIp,
    5,
    1800,
    'Muitas tentativas de cadastro. Aguarde alguns minutos antes de tentar novamente.'
);

if ($name === '') {
    $errors['name'] = 'Informe seu nome completo.';
}

if (!is_valid_email($email)) {
    $errors['email'] = 'Informe um e-mail válido.';
}

if (!password_is_strong($password)) {
    $errors['password'] = 'Use entre 8 e 128 caracteres, com maiúscula, minúscula e número.';
}

if ($password !== $passwordConfirmation) {
    $errors['password_confirmation'] = 'A confirmação precisa ser igual à senha.';
}

if (!$termsAccepted) {
    $errors['terms_accepted'] = 'Leia e aceite os Termos de Uso e a Política de Privacidade para continuar.';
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

    if (user_email_exists($pdo, $email)) {
        json_response([
            'ok' => false,
            'message' => 'Este e-mail já está cadastrado. Entre com sua senha ou use outro e-mail.',
            'errors' => [
                'email' => 'E-mail já cadastrado.',
            ],
        ], 409);
    }

    $user = create_user_account(
        $pdo,
        $name,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        $termsAccepted,
        (string) ($legal['terms_version'] ?? ''),
        (string) ($legal['privacy_version'] ?? ''),
        client_ip(),
        client_user_agent()
    );

    $sessionUser = regenerate_authenticated_session($user);

    json_response([
        'ok' => true,
        'message' => 'Cadastro concluído. Você já está conectado.',
        'csrfToken' => csrf_token(),
        'user' => $sessionUser,
    ], 201);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        json_response([
            'ok' => false,
            'message' => 'Este e-mail já está cadastrado.',
            'errors' => [
                'email' => 'E-mail já cadastrado.',
            ],
        ], 409);
    }

    log_backend_exception($exception, 'register_db_error');
    json_response([
        'ok' => false,
        'message' => 'Não foi possível criar o cadastro agora. Tente novamente em instantes.',
    ], 500);
} catch (Throwable $exception) {
    log_backend_exception($exception, 'register_failed');
    json_response([
        'ok' => false,
        'message' => safe_database_error_message(
            $exception,
            'Configuração indisponível. Verifique os dados do banco de dados.'
        ),
    ], 500);
}
