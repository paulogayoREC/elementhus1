<?php

declare(strict_types=1);

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/Validation.php';
require_once __DIR__ . '/Http.php';
require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/RateLimiter.php';
require_once __DIR__ . '/SchemaManager.php';

function safe_database_error_message(Throwable $exception, string $fallback): string
{
    $safeMessages = [
        'Configuração do banco de dados incompleta.',
        'Senha do banco de dados não configurada.',
        'Extensão PDO do PHP indisponível.',
        'Extensão pdo_mysql do PHP indisponível.',
    ];

    $message = $exception->getMessage();

    if (in_array($message, $safeMessages, true)) {
        return $message;
    }

    return $fallback;
}

register_api_error_handlers();
start_secure_session();
send_api_security_headers();
limit_request_body_size();
