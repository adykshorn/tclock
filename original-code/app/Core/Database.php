<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(array $config, ?string $timezone = null): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        self::$pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        if ($timezone) {
            self::applyTimezone(self::$pdo, $timezone);
        }

        return self::$pdo;
    }

    public static function applyTimezone(PDO $pdo, string $timezone): void
    {
        $offset = (new \DateTimeImmutable('now', new \DateTimeZone($timezone)))->format('P');
        $pdo->exec("SET time_zone = '{$offset}'");
    }
}
