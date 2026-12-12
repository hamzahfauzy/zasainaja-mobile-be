<?php

namespace App\Core;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;
    public static function connection(): PDO
    {
        if (!self::$pdo) {
            $c = require dirname(__DIR__, 2) . '/config/database.php';
            self::$pdo = new PDO($c['dsn'], $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        }
        return self::$pdo;
    }
}
