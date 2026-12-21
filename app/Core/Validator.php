<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight Server-Side Input Validator (Zero Dependencies)
 */
final class Validator
{
    /** @var array<string, string[]> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules Pipe-delimited rules: required|string|email|int|min:N|max:N|in:a,b
     */
    public function validate(array $data, array $rules): bool
    {
        $this->errors = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $ruleList = array_filter(array_map('trim', explode('|', $ruleString)));

            $isRequired = in_array('required', $ruleList, true);
            $isEmpty = $value === null || (is_string($value) && trim($value) === '');

            if ($isRequired && $isEmpty) {
                $this->addError($field, sprintf('%s is required.', $field));
                continue;
            }
            if (!$isRequired && $isEmpty) {
                continue;
            }

            foreach ($ruleList as $rule) {
                if ($rule === 'required') {
                    continue;
                }
                if ($rule === 'string' && !is_string($value)) {
                    $this->addError($field, sprintf('%s must be a string.', $field));
                } elseif ($rule === 'email' && (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false)) {
                    $this->addError($field, sprintf('%s must be a valid email address.', $field));
                } elseif ($rule === 'int' && filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $this->addError($field, sprintf('%s must be an integer.', $field));
                } elseif ($rule === 'positive_int' && (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value <= 0)) {
                    $this->addError($field, sprintf('%s must be a positive integer.', $field));
                } elseif (str_starts_with($rule, 'min:')) {
                    $min = (int) substr($rule, 4);
                    if (is_string($value) && mb_strlen(trim($value)) < $min) {
                        $this->addError($field, sprintf('%s must be at least %d characters.', $field, $min));
                    } elseif (is_numeric($value) && (float) $value < $min && !is_string($value)) {
                        $this->addError($field, sprintf('%s must be at least %d.', $field, $min));
                    }
                } elseif (str_starts_with($rule, 'max:')) {
                    $max = (int) substr($rule, 4);
                    if (is_string($value) && mb_strlen(trim($value)) > $max) {
                        $this->addError($field, sprintf('%s must not exceed %d characters.', $field, $max));
                    }
                } elseif (str_starts_with($rule, 'in:')) {
                    $allowed = array_map('trim', explode(',', substr($rule, 3)));
                    if (!in_array((string) $value, $allowed, true)) {
                        $this->addError($field, sprintf('%s must be one of: %s.', $field, implode(', ', $allowed)));
                    }
                }
            }
        }

        return $this->errors === [];
    }

    /** @return array<string, string[]> */
    public function errors(): array
    {
        return $this->errors;
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
