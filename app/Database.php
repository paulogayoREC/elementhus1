<?php

declare(strict_types=1);

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        if (!class_exists('PDO')) {
            throw new RuntimeException('Extensão PDO do PHP indisponível.');
        }

        if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException('Extensão pdo_mysql do PHP indisponível.');
        }

        $config = require dirname(__DIR__) . '/config/database.php';
        if (!is_array($config)) {
            throw new RuntimeException('Configuração do banco de dados incompleta.');
        }

        foreach (['host', 'name', 'user'] as $requiredKey) {
            if (empty($config[$requiredKey])) {
                throw new RuntimeException('Configuração do banco de dados incompleta.');
            }
        }

        $password = (string) ($config['pass'] ?? '');
        $usesHostingerDefaults = (
            (string) $config['name'] === 'u994269801_bd_eat'
            || (string) $config['user'] === 'u994269801_paulogayo'
        );

        if (
            self::isPlaceholderPassword($password)
            || ($usesHostingerDefaults && $password === '')
        ) {
            throw new RuntimeException('Senha do banco de dados não configurada.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            (string) $config['host'],
            (string) ($config['port'] ?: '3306'),
            (string) $config['name'],
            (string) ($config['charset'] ?: 'utf8mb4')
        );

        $pdo = new PDO($dsn, (string) $config['user'], $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);

        // Mantém todas as colunas TIMESTAMP/CURRENT_TIMESTAMP alinhadas com gmdate() em UTC.
        $pdo->exec("SET time_zone = '+00:00'");

        self::$connection = $pdo;

        return self::$connection;
    }

    public static function isPlaceholderPassword(string $password): bool
    {
        return (
            strpos($password, 'COLOQUE_A_SENHA') !== false
            || strpos($password, 'SENHA_DO_MYSQL') !== false
            || strpos($password, 'SUA_SENHA_REAL') !== false
        );
    }
}
