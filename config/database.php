<?php

declare(strict_types=1);

final class Database
{
    private static ?PDO $instance = null;

    public static function getConnection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $host = (string) env('DB_HOST', '127.0.0.1');
        $port = (string) env('DB_PORT', '3306');
        $database = (string) env('DB_DATABASE', 'php_clinic_api');
        $username = (string) env('DB_USERNAME', 'root');
        $password = (string) env('DB_PASSWORD', '');
        $charset = (string) env('DB_CHARSET', 'utf8mb4');

        $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";

        self::$instance = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        // Keep MySQL session timezone aligned with application timezone offset.
        $tz = new DateTimeZone((string) env('APP_TIMEZONE', 'Asia/Tehran'));
        $offsetSeconds = $tz->getOffset(new DateTimeImmutable('now', $tz));
        $sign = $offsetSeconds >= 0 ? '+' : '-';
        $absOffset = abs($offsetSeconds);
        $hours = str_pad((string) intdiv($absOffset, 3600), 2, '0', STR_PAD_LEFT);
        $minutes = str_pad((string) intdiv($absOffset % 3600, 60), 2, '0', STR_PAD_LEFT);
        self::$instance->exec("SET time_zone = '{$sign}{$hours}:{$minutes}'");

        return self::$instance;
    }

    public static function reset(): void
    {
        self::$instance = null;
    }
}
