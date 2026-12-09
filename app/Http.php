<?php

declare(strict_types=1);

function request_is_secure(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if ($forwardedProto === 'https') {
        return true;
    }

    return ((string) ($_SERVER['SERVER_PORT'] ?? '')) === '443';
}

function request_method(): string
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

function request_content_length(): int
{
    return max(0, (int) ($_SERVER['CONTENT_LENGTH'] ?? 0));
}

function send_api_security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    if (function_exists('header_remove')) {
        header_remove('X-Powered-By');
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('X-Request-Id: ' . request_id());
}

function json_response(array $payload, int $statusCode = 200): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }

    $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code(500);
        }
        echo '{"ok":false,"message":"Erro interno ao serializar resposta."}';
        exit;
    }

    echo $encoded;
    exit;
}

function require_method($allowedMethods): void
{
    $allowed = array_map(
        static fn (string $method): string => strtoupper(trim($method)),
        is_array($allowedMethods) ? $allowedMethods : [(string) $allowedMethods]
    );

    if (!in_array(request_method(), $allowed, true)) {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            header('Allow: ' . implode(', ', $allowed));
        }
        json_response([
            'ok' => false,
            'message' => 'Método não permitido.',
        ], 405);
    }
}

function require_post(): void
{
    require_method('POST');
}

function limit_request_body_size(int $maxBytes = 32768): void
{
    if (!in_array(request_method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return;
    }

    if (request_content_length() <= $maxBytes) {
        return;
    }

    json_response([
        'ok' => false,
        'message' => 'A solicitação excede o tamanho permitido.',
    ], 413);
}

function request_json(int $maxBytes = 32768): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    if (strpos($contentType, 'application/json') !== false) {
        $rawBody = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($rawBody === false) {
            json_response([
                'ok' => false,
                'message' => 'Não foi possível ler os dados enviados.',
            ], 400);
        }

        if (strlen($rawBody) > $maxBytes) {
            json_response([
                'ok' => false,
                'message' => 'A solicitação excede o tamanho permitido.',
            ], 413);
        }

        $trimmed = trim($rawBody);
        $decoded = json_decode($trimmed === '' ? '{}' : $trimmed, true, 16);

        if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            json_response([
                'ok' => false,
                'message' => 'Não foi possível ler os dados enviados.',
            ], 400);
        }

        return $decoded;
    }

    return $_POST;
}

function ip_in_cidr(string $ip, string $cidr): bool
{
    $cidr = trim($cidr);
    if ($cidr === '') {
        return false;
    }

    if (strpos($cidr, '/') === false) {
        return strcasecmp($ip, $cidr) === 0;
    }

    [$subnet, $prefixLengthRaw] = explode('/', $cidr, 2);
    $ipBin = @inet_pton($ip);
    $subnetBin = @inet_pton(trim($subnet));

    if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
        return false;
    }

    $maxBits = strlen($ipBin) * 8;
    if (!preg_match('/^\d+$/', trim($prefixLengthRaw))) {
        return false;
    }

    $prefixLength = (int) trim($prefixLengthRaw);
    if ($prefixLength < 0 || $prefixLength > $maxBits) {
        return false;
    }

    $fullBytes = intdiv($prefixLength, 8);
    $remainingBits = $prefixLength % 8;

    if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
        return false;
    }

    if ($remainingBits === 0) {
        return true;
    }

    $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
    return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
}

function is_private_or_loopback_ip(string $ip): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return false;
    }

    return filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) === false;
}

function is_trusted_proxy_ip(string $ip): bool
{
    if (is_private_or_loopback_ip($ip)) {
        return true;
    }

    $configured = env_value('EAT_TRUSTED_PROXIES');
    if ($configured === '') {
        return false;
    }

    foreach (explode(',', $configured) as $entry) {
        if (ip_in_cidr($ip, $entry)) {
            return true;
        }
    }

    return false;
}

function client_ip(): ?string
{
    $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $validRemoteAddr = ($remoteAddr !== '' && filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false)
        ? $remoteAddr
        : null;

    $trustForwarded = (
        ($validRemoteAddr !== null && is_trusted_proxy_ip($validRemoteAddr))
        || (env_bool('EAT_TRUST_CLOUDFLARE') && !empty($_SERVER['HTTP_CF_RAY']))
    );

    if ($trustForwarded) {
        $forwardedCandidates = [
            trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '')),
            trim((string) (explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0] ?? '')),
        ];

        foreach ($forwardedCandidates as $candidate) {
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                return $candidate;
            }
        }
    }

    return $validRemoteAddr;
}

function client_user_agent(): ?string
{
    $userAgent = clean_text($_SERVER['HTTP_USER_AGENT'] ?? '', 255);
    return $userAgent !== '' ? $userAgent : null;
}

function register_api_error_handlers(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    if (function_exists('ini_set')) {
        ini_set('display_errors', '0');
        ini_set('html_errors', '0');
    }

    set_exception_handler(static function (Throwable $exception): void {
        log_backend_exception($exception, 'uncaught_exception');

        if (!headers_sent()) {
            send_api_security_headers();
            http_response_code(500);
        }

        echo json_encode([
            'ok' => false,
            'message' => 'Erro interno ao processar a solicitação.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    });

    register_shutdown_function(static function (): void {
        $error = error_get_last();
        if ($error === null) {
            return;
        }

        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
        if (!in_array($error['type'], $fatalTypes, true)) {
            return;
        }

        log_backend_event('critical', 'php_fatal_error', [
            'type' => $error['type'],
            'file' => basename((string) ($error['file'] ?? 'unknown')),
            'line' => (int) ($error['line'] ?? 0),
            'message' => (string) ($error['message'] ?? ''),
        ]);

        if (!headers_sent()) {
            send_api_security_headers();
            http_response_code(500);
            echo json_encode([
                'ok' => false,
                'message' => 'Erro interno temporário no servidor.',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    });
}
