<?php

declare(strict_types=1);

final class Response
{
    /**
     * @param array<string, mixed>|null $meta
     */
    public static function success(
        mixed $data = null,
        string $message = 'OK',
        int $statusCode = 200,
        ?array $meta = null
    ): never {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];

        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        self::send($payload, $statusCode);
    }

    /**
     * @param array<string, mixed> $errors
     */
    public static function error(
        string $message,
        int $statusCode = 400,
        array $errors = []
    ): never {
        $payload = [
            'success' => false,
            'message' => $message,
            'errors' => $errors === [] ? (object) [] : $errors,
        ];

        self::send($payload, $statusCode);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function send(array $payload, int $statusCode): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
