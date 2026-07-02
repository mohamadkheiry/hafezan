<?php

namespace App\Core;

use PDO;
use PDOException;

/**
 * لایه دسترسی به دیتابیس بر پایه PDO با Prepared Statements.
 * سازگار با PHP 7.4+
 */
class Database
{
    /** @var PDO|null */
    private static $pdo = null;

    /** @var string */
    private static $prefix = '';

    public static function boot(array $dbConfig)
    {
        self::$prefix = $dbConfig['prefix'] ?? '';
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $dbConfig['host'],
            $dbConfig['port'] ?? '3306',
            $dbConfig['name'],
            $dbConfig['charset'] ?? 'utf8mb4'
        );

        self::$pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
            PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE       => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES         => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]);
    }

    public static function isBooted()
    {
        return self::$pdo !== null;
    }

    /**
     * اتصال آزمایشی برای نصاب - بدون تنظیم اتصال سراسری
     */
    public static function testConnection(array $dbConfig)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $dbConfig['host'],
            $dbConfig['port'] ?? '3306',
            $dbConfig['name'],
            $dbConfig['charset'] ?? 'utf8mb4'
        );
        $pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
            PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT                  => 5,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]);
        return $pdo;
    }

    /** @return PDO */
    public static function pdo()
    {
        if (self::$pdo === null) {
            throw new \RuntimeException('Database not booted yet.');
        }
        return self::$pdo;
    }

    public static function table($name)
    {
        return self::$prefix . $name;
    }

    public static function prefix()
    {
        return self::$prefix;
    }

    public static function query($sql, array $params = [])
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetchAll($sql, array $params = [])
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function fetchOne($sql, array $params = [])
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function insertGetId($sql, array $params = [])
    {
        self::query($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    public static function beginTransaction()
    {
        self::pdo()->beginTransaction();
    }

    public static function commit()
    {
        self::pdo()->commit();
    }

    public static function rollBack()
    {
        if (self::pdo()->inTransaction()) {
            self::pdo()->rollBack();
        }
    }

    public static function transaction(callable $callback)
    {
        self::beginTransaction();
        try {
            $result = $callback();
            self::commit();
            return $result;
        } catch (\Throwable $e) {
            self::rollBack();
            throw $e;
        }
    }
}
