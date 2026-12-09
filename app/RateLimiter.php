<?php

declare(strict_types=1);

final class RateLimiter
{
    private const GC_PROBABILITY = 100;
    private const GC_MAX_AGE_SECONDS = 7200;
    private const GC_MAX_FILES_PER_RUN = 50;

    public static function storageDirectory(): string
    {
        static $directory = null;

        if ($directory === null) {
            $projectHash = substr(hash('sha256', dirname(__DIR__)), 0, 12);
            $directory = rtrim(sys_get_temp_dir(), '/\\')
                . DIRECTORY_SEPARATOR
                . 'eat-rate-limits-'
                . $projectHash;
        }

        if (!is_dir($directory)) {
            @mkdir($directory, 0700, true);
        }

        return $directory;
    }

    public static function storagePath(string $scope, string $identifier): string
    {
        return self::storageDirectory()
            . DIRECTORY_SEPARATOR
            . hash('sha256', $scope . '|' . $identifier)
            . '.json';
    }

    public static function hit(
        string $scope,
        string $identifier,
        int $maxAttempts,
        int $windowSeconds
    ): array {
        $normalizedIdentifier = clean_text($identifier, 200);
        if ($normalizedIdentifier === '') {
            $normalizedIdentifier = 'anon';
        }

        $maxAttempts = max(1, $maxAttempts);
        $windowSeconds = max(1, $windowSeconds);
        $storagePath = self::storagePath($scope, $normalizedIdentifier);
        $handle = @fopen($storagePath, 'c+');

        if ($handle === false) {
            log_backend_event('warning', 'rate_limit_storage_unavailable', ['scope' => $scope]);
            return [
                'allowed' => true,
                'limit' => $maxAttempts,
                'remaining' => $maxAttempts,
                'retry_after' => 0,
            ];
        }

        $now = time();

        try {
            if (!flock($handle, LOCK_EX)) {
                return [
                    'allowed' => true,
                    'limit' => $maxAttempts,
                    'remaining' => $maxAttempts,
                    'retry_after' => 0,
                ];
            }

            rewind($handle);
            $raw = stream_get_contents($handle);
            $payload = json_decode($raw ?: '{}', true);
            $timestamps = array_values(array_filter(
                array_map('intval', is_array($payload) ? (array) ($payload['timestamps'] ?? []) : []),
                static fn (int $timestamp): bool => $timestamp > ($now - $windowSeconds)
            ));

            if (count($timestamps) >= $maxAttempts) {
                $retryAfter = max(1, $windowSeconds - ($now - $timestamps[0]));
                return [
                    'allowed' => false,
                    'limit' => $maxAttempts,
                    'remaining' => 0,
                    'retry_after' => $retryAfter,
                ];
            }

            $timestamps[] = $now;

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, (string) json_encode(['timestamps' => $timestamps], JSON_UNESCAPED_SLASHES));
            fflush($handle);

            return [
                'allowed' => true,
                'limit' => $maxAttempts,
                'remaining' => max(0, $maxAttempts - count($timestamps)),
                'retry_after' => 0,
            ];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
            self::maybeGarbageCollect($now);
        }
    }

    public static function enforce(
        string $scope,
        string $identifier,
        int $maxAttempts,
        int $windowSeconds,
        string $message = 'Muitas tentativas. Aguarde um pouco e tente novamente.'
    ): void {
        $result = self::hit($scope, $identifier, $maxAttempts, $windowSeconds);

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            header('X-RateLimit-Limit: ' . $result['limit']);
            header('X-RateLimit-Remaining: ' . $result['remaining']);
        }

        if (!$result['allowed']) {
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                header('Retry-After: ' . $result['retry_after']);
            }

            log_backend_event('warning', 'rate_limit_exceeded', [
                'scope' => $scope,
                'retry_after' => $result['retry_after'],
            ]);

            json_response([
                'ok' => false,
                'message' => $message,
            ], 429);
        }
    }

    public static function clear(string $scope, string $identifier): void
    {
        $normalizedIdentifier = clean_text($identifier, 200);
        if ($normalizedIdentifier === '') {
            return;
        }

        $storagePath = self::storagePath($scope, $normalizedIdentifier);
        if (is_file($storagePath)) {
            @unlink($storagePath);
        }
    }

    private static function maybeGarbageCollect(int $now): void
    {
        try {
            if (random_int(1, self::GC_PROBABILITY) !== 1) {
                return;
            }
        } catch (Throwable $exception) {
            return;
        }

        $directory = self::storageDirectory();
        $handle = @opendir($directory);
        if ($handle === false) {
            return;
        }

        $deleted = 0;
        try {
            while (($entry = readdir($handle)) !== false) {
                if ($deleted >= self::GC_MAX_FILES_PER_RUN) {
                    break;
                }

                if ($entry === '.' || $entry === '..' || substr($entry, -5) !== '.json') {
                    continue;
                }

                $path = $directory . DIRECTORY_SEPARATOR . $entry;
                $mtime = @filemtime($path);
                if ($mtime !== false && ($now - $mtime) > self::GC_MAX_AGE_SECONDS) {
                    if (@unlink($path)) {
                        $deleted++;
                    }
                }
            }
        } finally {
            closedir($handle);
        }
    }
}

function rate_limit_storage_path(string $scope, string $identifier): string
{
    return RateLimiter::storagePath($scope, $identifier);
}

function apply_rate_limit(
    string $scope,
    string $identifier,
    int $maxAttempts,
    int $windowSeconds,
    string $message = 'Muitas tentativas. Aguarde um pouco e tente novamente.'
): void {
    RateLimiter::enforce($scope, $identifier, $maxAttempts, $windowSeconds, $message);
}

function clear_rate_limit(string $scope, string $identifier): void
{
    RateLimiter::clear($scope, $identifier);
}
