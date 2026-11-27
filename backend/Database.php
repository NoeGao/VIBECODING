<?php

declare(strict_types=1);

final class Database
{
    public static function open(?string $location = null): PDO
    {
        if ($location === null) {
            $directory = __DIR__ . '/data';
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('No se pudo crear el directorio de datos.');
            }
            $location = $directory . '/attendance.sqlite';
        }

        $db = new PDO('sqlite:' . $location, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON');
        if ((int) $db->query('PRAGMA user_version')->fetchColumn() < 2) {
            self::migrate($db);
        }
        return $db;
    }

    private static function migrate(PDO $db): void
    {
        $db->exec('BEGIN IMMEDIATE');
        try {
            if ((int) $db->query('PRAGMA user_version')->fetchColumn() < 2) {
                $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
                $db->exec(file_get_contents(__DIR__ . '/migrations/002-school.sql'));
                $db->exec('PRAGMA user_version = 2');
            }
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }
    }
}
