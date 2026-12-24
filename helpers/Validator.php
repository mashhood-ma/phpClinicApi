<?php

declare(strict_types=1);

final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'name' => 'نام و نام خانوادگی',
        'mobile' => 'شماره موبایل',
        'email' => 'ایمیل',
        'password' => 'رمز عبور',
        'identifier' => 'شماره موبایل یا ایمیل',
        'address' => 'آدرس',
        'phone' => 'شماره تماس',
        'is_active' => 'وضعیت فعال بودن',
        'clinic_id' => 'کلینیک',
        'doctor_id' => 'پزشک',
        'patient_id' => 'بیمار',
        'slot_id' => 'زمان نوبت',
        'specialty' => 'تخصص',
        'medical_license_number' => 'کد نظام پزشکی',
        'profile_image' => 'تصویر پروفایل',
        'biography' => 'بیوگرافی',
        'work_experience' => 'سوابق کاری',
        'day_of_week' => 'روز هفته',
        'start_time' => 'ساعت شروع',
        'end_time' => 'ساعت پایان',
        'slot_duration_minutes' => 'مدت هر نوبت (دقیقه)',
        'date' => 'تاریخ',
        'start_date' => 'تاریخ شروع',
        'end_date' => 'تاریخ پایان',
        'reason' => 'دلیل',
        'notes' => 'توضیحات',
        'status' => 'وضعیت',
        'from' => 'تاریخ شروع',
        'to' => 'تاریخ پایان',
    ];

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
            $firstError = reset($this->errors);
            $message = is_string($firstError) && $firstError !== ''
                ? $firstError
                : 'اطلاعات ارسال‌شده معتبر نیست.';
            throw new ApiException($message, 422, $this->errors);
        }
    }

    private function label(string $field): string
    {
        return self::FIELD_LABELS[$field] ?? $field;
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
        $label = $this->label($field);

        switch ($rule) {
            case 'required':
                if ($value === null || (is_string($value) && trim($value) === '') || (is_array($value) && $value === [])) {
                    $this->errors[$field] = "فیلد {$label} الزامی است.";
                }
                break;

            case 'string':
                if (!is_string($value)) {
                    $this->errors[$field] = "فیلد {$label} باید از نوع متن باشد.";
                }
                break;

            case 'integer':
                if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value) === 1)) {
                    $this->errors[$field] = "فیلد {$label} باید عدد صحیح باشد.";
                }
                break;

            case 'boolean':
                if (!is_bool($value) && !in_array($value, [0, 1, '0', '1', 'true', 'false'], true)) {
                    $this->errors[$field] = "فیلد {$label} باید مقدار منطقی (true یا false) باشد.";
                }
                break;

            case 'email':
                if (!is_string($value) || filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
                    $this->errors[$field] = "فیلد {$label} باید یک ایمیل معتبر باشد.";
                }
                break;

            case 'mobile':
                if (!is_string($value) || preg_match('/^(\+98|0098|0)?9\d{9}$/', trim($value)) !== 1) {
                    $this->errors[$field] = "فیلد {$label} باید یک شماره موبایل معتبر ایرانی باشد (مثلاً 09123456789).";
                }
                break;

            case 'min':
                $min = (int) $param;
                if ($isIntegerField || (!$isStringField && !is_string($value))) {
                    if (is_numeric($value) && (float) $value < $min) {
                        $this->errors[$field] = "مقدار فیلد {$label} نباید کمتر از {$min} باشد.";
                    }
                } elseif (is_string($value) && mb_strlen(trim($value)) < $min) {
                    $this->errors[$field] = "فیلد {$label} باید حداقل {$min} کاراکتر باشد.";
                }
                break;

            case 'max':
                $max = (int) $param;
                if ($isIntegerField || (!$isStringField && !is_string($value))) {
                    if (is_numeric($value) && (float) $value > $max) {
                        $this->errors[$field] = "مقدار فیلد {$label} نباید بیشتر از {$max} باشد.";
                    }
                } elseif (is_string($value) && mb_strlen(trim($value)) > $max) {
                    $this->errors[$field] = "فیلد {$label} نباید بیشتر از {$max} کاراکتر باشد.";
                }
                break;

            case 'in':
                $allowed = array_map('trim', explode(',', (string) $param));
                if (!in_array((string) $value, $allowed, true)) {
                    $this->errors[$field] = "مقدار فیلد {$label} باید یکی از موارد مجاز باشد: " . implode('، ', $allowed) . '.';
                }
                break;

            case 'date':
                if (!is_string($value) || !self::isValidDate($value)) {
                    $this->errors[$field] = "فیلد {$label} باید تاریخ معتبر با فرمت YYYY-MM-DD باشد.";
                }
                break;

            case 'time':
                if (!is_string($value) || !self::isValidTime($value)) {
                    $this->errors[$field] = "فیلد {$label} باید ساعت معتبر با فرمت HH:MM یا HH:MM:SS باشد.";
                }
                break;

            case 'url':
                if (!is_string($value) || filter_var(trim($value), FILTER_VALIDATE_URL) === false) {
                    $this->errors[$field] = "فیلد {$label} باید یک آدرس اینترنتی (URL) معتبر باشد.";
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
