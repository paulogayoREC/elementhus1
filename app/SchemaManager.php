<?php

declare(strict_types=1);

final class SchemaManager
{
    /** @var array<string, bool> */
    private static array $verifiedTables = [];

    public static function isMissingTableException(PDOException $exception): bool
    {
        $code = (string) $exception->getCode();
        $message = $exception->getMessage();

        return (
            $code === '42S02'
            || strpos($message, '1146') !== false
            || stripos($message, 'Base table or view not found') !== false
            || stripos($message, 'no such table') !== false
        );
    }

    public static function tableExists(PDO $pdo, string $probeSql): bool
    {
        try {
            $pdo->query($probeSql);
            return true;
        } catch (PDOException $exception) {
            if (self::isMissingTableException($exception)) {
                return false;
            }

            throw $exception;
        }
    }

    public static function ensureTable(
        PDO $pdo,
        string $tableKey,
        string $probeSql,
        string $createSql
    ): void {
        if (!empty(self::$verifiedTables[$tableKey])) {
            return;
        }

        if (self::tableExists($pdo, $probeSql)) {
            self::$verifiedTables[$tableKey] = true;
            return;
        }

        $pdo->exec($createSql);
        self::$verifiedTables[$tableKey] = true;
    }

    public static function resetCache(): void
    {
        self::$verifiedTables = [];
    }
}
