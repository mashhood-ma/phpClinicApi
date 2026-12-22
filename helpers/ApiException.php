<?php

declare(strict_types=1);

final class ApiException extends RuntimeException
{
    /** @var array<string, mixed> */
    private array $errors;
    private int $statusCode;

    /**
     * @param array<string, mixed> $errors
     */
    public function __construct(string $message, int $statusCode = 400, array $errors = [], ?Throwable $previous = null)
    {
        parent::__construct($message, $statusCode, $previous);
        $this->statusCode = $statusCode;
        $this->errors = $errors;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
