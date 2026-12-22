<?php

declare(strict_types=1);

final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     */
    public function validate(array $data, array $rules): bool
    {
        $this->errors = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $fieldRules = array_filter(array_map('trim', explode('|', $ruleString)));
            $isNullable = in_array('nullable', $fieldRules, true);
            $isPresent = array_key_exists($field, $data);

            if (in_array('sometimes', $fieldRules, true) && !$isPresent) {
                continue;
            }

            if ($isNullable && ($value === null || $value === '')) {
                continue;
            }

            $isStringField = in_array('string', $fieldRules, true);
            $isIntegerField = in_array('integer', $fieldRules, true);

            foreach ($fieldRules as $rule) {
                if ($rule === 'nullable' || $rule === 'sometimes') {
                    continue;
                }

                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $this->applyRule($field, $value, $name, $param, $isStringField, $isIntegerField);

                if (isset($this->errors[$field])) {
                    break;
                }
            }
        }

        return $this->errors === [];
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function passes(array $data, array $rules): void
    {
        if (!$this->validate($data, $rules)) {
            throw new ApiException('Validation failed.', 422, $this->errors);
        }
    }

    private function applyRule(
        string $field,
        mixed $value,
        string $rule,
        ?string $param,
        bool $isStringField = false,
        bool $isIntegerField = false
    ): void
    {
        switch ($rule) {
            case 'required':
                if ($value === null || (is_string($value) && trim($value) === '') || (is_array($value) && $value === [])) {
                    $this->errors[$field] = "The {$field} field is required.";
                }
                break;

            case 'string':
                if (!is_string($value)) {
                    $this->errors[$field] = "The {$field} field must be a string.";
                }
                break;

            case 'integer':
                if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value) === 1)) {
                    $this->errors[$field] = "The {$field} field must be an integer.";
                }
                break;

            case 'boolean':
                if (!is_bool($value) && !in_array($value, [0, 1, '0', '1', 'true', 'false'], true)) {
                    $this->errors[$field] = "The {$field} field must be a boolean.";
                }
                break;

            case 'email':
                if (!is_string($value) || filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
                    $this->errors[$field] = "The {$field} field must be a valid email address.";
                }
                break;

            case 'mobile':
                if (!is_string($value) || preg_match('/^(\+98|0098|0)?9\d{9}$/', trim($value)) !== 1) {
                    $this->errors[$field] = "The {$field} field must be a valid Iranian mobile number.";
                }
                break;

            case 'min':
                $min = (int) $param;
                if ($isIntegerField || (!$isStringField && !is_string($value))) {
                    if (is_numeric($value) && (float) $value < $min) {
                        $this->errors[$field] = "The {$field} field must be at least {$min}.";
                    }
                } elseif (is_string($value) && mb_strlen(trim($value)) < $min) {
                    $this->errors[$field] = "The {$field} field must be at least {$min} characters.";
                }
                break;

            case 'max':
                $max = (int) $param;
                if ($isIntegerField || (!$isStringField && !is_string($value))) {
                    if (is_numeric($value) && (float) $value > $max) {
                        $this->errors[$field] = "The {$field} field may not exceed {$max}.";
                    }
                } elseif (is_string($value) && mb_strlen(trim($value)) > $max) {
                    $this->errors[$field] = "The {$field} field may not exceed {$max} characters.";
                }
                break;

            case 'in':
                $allowed = array_map('trim', explode(',', (string) $param));
                if (!in_array((string) $value, $allowed, true)) {
                    $this->errors[$field] = "The {$field} field must be one of: " . implode(', ', $allowed) . '.';
                }
                break;

            case 'date':
                if (!is_string($value) || !self::isValidDate($value)) {
                    $this->errors[$field] = "The {$field} field must be a valid date (YYYY-MM-DD).";
                }
                break;

            case 'time':
                if (!is_string($value) || !self::isValidTime($value)) {
                    $this->errors[$field] = "The {$field} field must be a valid time (HH:MM or HH:MM:SS).";
                }
                break;

            case 'url':
                if (!is_string($value) || filter_var(trim($value), FILTER_VALIDATE_URL) === false) {
                    $this->errors[$field] = "The {$field} field must be a valid URL.";
                }
                break;
        }
    }

    public static function normalizeMobile(string $mobile): string
    {
        $digits = preg_replace('/\s+|-/', '', trim($mobile)) ?? '';
        if (str_starts_with($digits, '+98')) {
            $digits = '0' . substr($digits, 3);
        } elseif (str_starts_with($digits, '0098')) {
            $digits = '0' . substr($digits, 4);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    public static function normalizeTime(string $time): string
    {
        $trimmed = trim($time);
        if (preg_match('/^\d{2}:\d{2}$/', $trimmed) === 1) {
            return $trimmed . ':00';
        }
        return $trimmed;
    }

    public static function isValidDate(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    public static function isValidTime(string $time): bool
    {
        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time) !== 1) {
            return false;
        }
        $normalized = self::normalizeTime($time);
        $dt = DateTimeImmutable::createFromFormat('H:i:s', $normalized);
        return $dt !== false && $dt->format('H:i:s') === $normalized;
    }
}
