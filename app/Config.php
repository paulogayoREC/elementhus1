<?php

declare(strict_types=1);

function env_value(string $key, string $default = ''): string
{
    $value = getenv($key);
    if ($value === false || trim($value) === '') {
        return $default;
    }

    return trim($value);
}

function env_bool(string $key, bool $default = false): bool
{
    $raw = env_value($key);
    if ($raw === '') {
        return $default;
    }

    return in_array(strtolower($raw), ['1', 'true', 'yes', 'on'], true);
}

function legal_config(): array
{
    static $config = null;

    if ($config === null) {
        $loaded = require dirname(__DIR__) . '/config/legal.php';
        $config = is_array($loaded) ? $loaded : [];
    }

    return $config;
}

function site_config(): array
{
    return legal_config();
}

function site_domain(): string
{
    $config = legal_config();
    $domain = strtolower((string) ($config['domain'] ?? 'encontreaquitech.com'));
    $domain = preg_replace('/[^a-z0-9.-]/', '', $domain) ?: 'encontreaquitech.com';

    return $domain;
}

function site_origin(): string
{
    return 'https://' . site_domain();
}

function build_site_url(string $path): string
{
    return rtrim(site_origin(), '/') . '/' . ltrim($path, '/');
}

function lofi_allowed_video_ids(): array
{
    return [
        'XsFkW-qZ8ZI',
        '218ELDhIiGY',
        'hb1fepHU_Jg',
        'd3HNN_DEjKI',
        '7gtIh5dF9Xk',
        'q_BCyHd0vhA',
        '7TX_d6HA74M',
        '9VcdqwYfwBo',
        'GSep96CLsgo',
        'xDih5SwFs_c',
    ];
}

function primary_admin_emails(): array
{
    $emails = ['paulogayo@proton.me'];
    $extra = env_value('EAT_ADMIN_EMAILS');
    if ($extra !== '') {
        foreach (explode(',', $extra) as $candidate) {
            $normalized = strtolower(trim($candidate));
            if ($normalized !== '' && filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false) {
                $emails[] = $normalized;
            }
        }
    }

    return array_values(array_unique($emails));
}

function is_primary_admin_email(string $email): bool
{
    return in_array(strtolower(trim($email)), primary_admin_emails(), true);
}

function maintenance_flag_path(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'maintenance.flag';
}

function is_maintenance_mode_enabled(): bool
{
    return is_file(maintenance_flag_path());
}
