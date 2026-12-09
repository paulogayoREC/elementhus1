<?php

declare(strict_types=1);

function request_id(): string
{
    static $id = null;

    if ($id === null) {
        try {
            $id = bin2hex(random_bytes(8));
        } catch (Throwable $exception) {
            $id = substr(hash('sha256', uniqid('eat', true)), 0, 16);
        }
    }

    return $id;
}

function log_sanitize_value(string $value, int $maxLength = 300): string
{
    $sanitized = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '';
    $sanitized = trim($sanitized);

    if (function_exists('mb_substr')) {
        return mb_substr($sanitized, 0, $maxLength, 'UTF-8');
    }

    return substr($sanitized, 0, $maxLength);
}

function log_backend_event(string $level, string $event, array $context = []): void
{
    $safeContext = [];
    foreach ($context as $key => $value) {
        $safeKey = log_sanitize_value((string) $key, 64);
        if ($safeKey === '') {
            continue;
        }

        if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
            $safeContext[$safeKey] = $value;
        } else {
            $safeContext[$safeKey] = log_sanitize_value((string) $value, 240);
        }
    }

    $entry = [
        'ts' => gmdate('Y-m-d\TH:i:s\Z'),
        'level' => strtolower(log_sanitize_value($level, 16)),
        'request_id' => request_id(),
        'method' => strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'CLI')),
        'endpoint' => basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'unknown')),
        'event' => log_sanitize_value($event, 80),
        'context' => $safeContext,
    ];

    $encoded = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    error_log($encoded !== false ? $encoded : '[eat-backend] ' . $entry['event']);
}

function log_backend_exception(Throwable $exception, string $event = 'backend_exception', array $context = []): void
{
    $context['exception_class'] = get_class($exception);
    $context['exception_code'] = (string) $exception->getCode();
    $context['file'] = basename($exception->getFile());
    $context['line'] = $exception->getLine();
    $context['message'] = $exception->getMessage();

    log_backend_event('error', $event, $context);
}
