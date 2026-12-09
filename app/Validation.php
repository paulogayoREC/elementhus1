<?php

declare(strict_types=1);

function text_length(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    $count = @preg_match_all('/./us', $value);
    if (is_int($count)) {
        return $count;
    }

    return strlen($value);
}

function utf8_truncate(string $value, int $maxLength): string
{
    if ($maxLength <= 0) {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }

    $chars = @preg_split('//u', $value, $maxLength + 1, PREG_SPLIT_NO_EMPTY);
    if (is_array($chars)) {
        return implode('', array_slice($chars, 0, $maxLength));
    }

    return substr($value, 0, $maxLength);
}

function clean_text($value, int $maxLength): string
{
    $text = (string) $value;
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';

    return utf8_truncate($text, $maxLength);
}

function normalize_email($value): string
{
    return strtolower(trim((string) $value));
}

function is_valid_email(string $email, int $maxLength = 190): bool
{
    if ($email === '' || strlen($email) > $maxLength) {
        return false;
    }

    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function password_is_strong(string $password): bool
{
    $length = text_length($password);
    if ($length < 8 || $length > 128) {
        return false;
    }

    return (bool) preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/u', $password);
}

function password_exceeds_login_limit(string $password): bool
{
    return strlen($password) > 1024;
}

function bool_from_input($value): bool
{
    return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
}

function is_valid_slug(string $slug, int $maxLength = 120): bool
{
    if ($slug === '' || strlen($slug) > $maxLength) {
        return false;
    }

    return (bool) preg_match('/^[a-z0-9][a-z0-9._-]{0,119}$/i', $slug);
}

function parse_bounded_int($value, int $default, int $min, int $max): int
{
    if ($value === null || $value === '') {
        return max($min, min($max, $default));
    }

    if (is_int($value)) {
        $parsed = $value;
    } elseif (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
        $parsed = (int) trim($value);
    } else {
        $parsed = $default;
    }

    return max($min, min($max, $parsed));
}
