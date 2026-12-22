<?php

declare(strict_types=1);

/**
 * CLI helper script to initialize the database schema and seed initial data.
 * Usage: php database/setup.php [--seed] [--fresh]
 */

require_once __DIR__ . '/../config/env.php';
loadEnv(__DIR__ . '/../.env');

$args = array_slice($argv, 1);
$shouldSeed = in_array('--seed', $args, true);
$fresh = in_array('--fresh', $args, true);

$host = (string) env('DB_HOST', '127.0.0.1');
$port = (string) env('DB_PORT', '3306');
$dbName = (string) env('DB_DATABASE', 'php_clinic_api');
$user = (string) env('DB_USERNAME', 'root');
$pass = (string) env('DB_PASSWORD', '');
$charset = (string) env('DB_CHARSET', 'utf8mb4');

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};charset={$charset}",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => true,
        ]
    );

    if ($fresh) {
        $safeDb = str_replace('`', '``', $dbName);
        $pdo->exec("DROP DATABASE IF EXISTS `{$safeDb}`");
        echo "Dropped database '{$dbName}'.\n";
    }

    $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
    if ($schemaSql === false) {
        throw new RuntimeException('Unable to read database/schema.sql');
    }

    $pdo->exec($schemaSql);
    echo "Schema applied successfully for database '{$dbName}'.\n";

    if ($shouldSeed) {
        $seedSql = file_get_contents(__DIR__ . '/seed.sql');
        if ($seedSql === false) {
            throw new RuntimeException('Unable to read database/seed.sql');
        }
        $pdo->exec($seedSql);
        echo "Seed data inserted successfully.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Database setup failed: ' . $e->getMessage() . "\n");
    exit(1);
}
