<?php

namespace App\Core;

class MigrationRunner
{
    public static function run(array $dbConfig)
    {
        $pdo = Database::testConnection($dbConfig);
        $pdo->exec('SET NAMES utf8mb4');

        $migrationsTable = $dbConfig['prefix'] . 'migrations';
        $pdo->exec("CREATE TABLE IF NOT EXISTS `$migrationsTable` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            migration VARCHAR(191) NOT NULL,
            run_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_migration (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $already = $pdo->query("SELECT migration FROM `$migrationsTable`")->fetchAll(\PDO::FETCH_COLUMN);

        $dir = base_path('database/migrations');
        $files = glob($dir . '/*.sql');
        sort($files);

        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $already, true)) {
                continue;
            }
            $sql = file_get_contents($file);
            $sql = str_replace('{{prefix}}', $dbConfig['prefix'], $sql);

            self::executeMultiStatement($pdo, $sql);

            $stmt = $pdo->prepare("INSERT INTO `$migrationsTable` (migration) VALUES (:m)");
            $stmt->execute(['m' => $name]);
            $applied[] = $name;
        }

        return $applied;
    }

    private static function executeMultiStatement(\PDO $pdo, $sql)
    {
        $statements = array_filter(array_map('trim', explode(";\n", str_replace(";\r\n", ";\n", $sql))));
        foreach ($statements as $statement) {
            // حذف خطوط کامنت ابتدای بلوک (مثل «-- توضیح»)؛ چون یک بلوک ممکن است با
            // کامنت شروع و با یک CREATE TABLE واقعی ادامه یابد، کل بلوک را رد نمی‌کنیم.
            $lines = explode("\n", $statement);
            while (!empty($lines) && strpos(trim($lines[0]), '--') === 0) {
                array_shift($lines);
            }
            $statement = trim(implode("\n", $lines));
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
        }
    }
}
