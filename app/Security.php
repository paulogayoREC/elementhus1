<?php

declare(strict_types=1);

const EAT_DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
const EAT_SESSION_IDLE_TIMEOUT = 86400; // 24 horas

function start_secure_session(int $idleTimeoutSeconds = EAT_SESSION_IDLE_TIMEOUT): void
{
    if (PHP_SAPI === 'cli') {
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        return;
    }

    $isSecureRequest = request_is_secure();

    if (function_exists('ini_set')) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        if ($isSecureRequest) {
            ini_set('session.cookie_secure', '1');
        }
        if (PHP_VERSION_ID < 80400) {
            ini_set('session.sid_length', '48');
        }
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('eat_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isSecureRequest,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    $now = time();
    if (isset($_SESSION['user'])) {
        $lastActivity = (int) ($_SESSION['last_activity'] ?? $now);
        if ($idleTimeoutSeconds > 0 && ($now - $lastActivity) > $idleTimeoutSeconds) {
            unset($_SESSION['user'], $_SESSION['auth_at'], $_SESSION['last_activity']);
            session_regenerate_id(true);
            rotate_csrf_token();
        } else {
            $_SESSION['last_activity'] = $now;
        }
    }
}

function current_request_origin(): ?string
{
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return null;
    }

    return (request_is_secure() ? 'https://' : 'http://') . strtolower($host);
}

function normalized_origin(string $url): ?string
{
    $parts = parse_url(trim($url));
    if (!is_array($parts)) {
        return null;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    if ($scheme === '' || $host === '') {
        return null;
    }

    $port = isset($parts['port']) ? (int) $parts['port'] : null;
    $isDefaultPort = (
        $port === null
        || ($scheme === 'https' && $port === 443)
        || ($scheme === 'http' && $port === 80)
    );

    return $scheme . '://' . $host . ($isDefaultPort ? '' : ':' . $port);
}

function require_same_origin_request(): void
{
    $currentOrigin = current_request_origin();
    if ($currentOrigin === null) {
        return;
    }

    $normalizedCurrent = normalized_origin($currentOrigin);
    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));

    if ($origin !== '') {
        if (normalized_origin($origin) !== $normalizedCurrent) {
            log_backend_event('warning', 'origin_mismatch', ['source' => 'origin']);
            json_response([
                'ok' => false,
                'message' => 'Origem da requisição não autorizada.',
            ], 403);
        }

        return;
    }

    if ($referer !== '' && normalized_origin($referer) !== $normalizedCurrent) {
        log_backend_event('warning', 'origin_mismatch', ['source' => 'referer']);
        json_response([
            'ok' => false,
            'message' => 'Origem da requisição não autorizada.',
        ], 403);
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function rotate_csrf_token(): string
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function require_csrf(): void
{
    require_same_origin_request();

    $sentToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');

    if ($sentToken === '' || $sessionToken === '' || !hash_equals($sessionToken, $sentToken)) {
        json_response([
            'ok' => false,
            'message' => 'Sessão expirada. Atualize a página e tente novamente.',
        ], 419);
    }
}

function honeypot_triggered(array $data, string $fieldName = 'website'): bool
{
    return clean_text($data[$fieldName] ?? '', 120) !== '';
}

function session_user_payload(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'name' => (string) $user['name'],
        'email' => (string) $user['email'],
    ];
}

function regenerate_authenticated_session(array $user): array
{
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    rotate_csrf_token();
    $now = time();
    $_SESSION['user'] = session_user_payload($user);
    $_SESSION['auth_at'] = $now;
    $_SESSION['last_activity'] = $now;

    return $_SESSION['user'];
}

function clear_authenticated_session(): void
{
    unset($_SESSION['user'], $_SESSION['auth_at'], $_SESSION['last_activity']);

    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    rotate_csrf_token();
}

function verify_password_constant_time(string $password, ?string $storedHash): bool
{
    if ($storedHash === null || $storedHash === '') {
        password_verify($password, EAT_DUMMY_PASSWORD_HASH);
        return false;
    }

    return password_verify($password, $storedHash);
}
