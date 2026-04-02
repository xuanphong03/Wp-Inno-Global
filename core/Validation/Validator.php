<?php

namespace App\Core\Validation;

use App\Core\Validation\Rules;

class Validator
{
    protected $data;
    protected $rules;
    protected $errors = [];
    protected $validated = [];

    public function __construct(array $data, array $rules)
    {
        $this->data = $data;
        $this->rules = $rules;
    }

    /**
     * Validate data against rules
     *
     * @return bool
     */
    public function validate(): bool
    {
        $this->errors = [];
        $this->validated = [];

        foreach ($this->rules as $field => $ruleString) {
            $rules = $this->parseRules($ruleString);
            
            // Check if field has 'sometimes' rule and is not present
            $hasSometimes = in_array('sometimes', $rules);
            $value = $this->getNestedValue($field);
            
            // Skip validation if 'sometimes' and field is not present
            if ($hasSometimes && ($value === null || $value === '')) {
                continue;
            }

            foreach ($rules as $rule) {
                // Skip 'sometimes' rule itself
                if ($rule === 'sometimes') {
                    continue;
                }
                $this->applyRule($field, $value, $rule);
            }

            if (!isset($this->errors[$field])) {
                $this->setNestedValue($this->validated, $field, $value);
            }
        }

        return empty($this->errors);
    }

    /**
     * Parse rule string into array
     *
     * @param string $ruleString
     * @return array
     */
    protected function parseRules(string $ruleString): array
    {
        return explode('|', $ruleString);
    }

    /**
     * Apply validation rule
     *
     * @param string $field
     * @param mixed $value
     * @param string $rule
     * @return void
     */
    protected function applyRule(string $field, $value, string $rule): void
    {
        $parts = explode(':', $rule);
        $ruleName = $parts[0];
        $ruleValue = $parts[1] ?? null;

        switch ($ruleName) {
            case 'required':
                if (Rules::required($value)) {
                    $this->addError($field, "The {$field} field is required.");
                }
                break;

            case 'email':
                if (!Rules::email($value)) {
                    $this->addError($field, "The {$field} must be a valid email address.");
                }
                break;

            case 'min':
                if (!Rules::min($value, (int) $ruleValue)) {
                    $this->addError($field, "The {$field} must be at least {$ruleValue} characters.");
                }
                break;

            case 'max':
                if (!Rules::max($value, (int) $ruleValue)) {
                    $this->addError($field, "The {$field} may not be greater than {$ruleValue} characters.");
                }
                break;

            case 'numeric':
                if (!Rules::numeric($value)) {
                    $this->addError($field, "The {$field} must be a number.");
                }
                break;

            case 'integer':
                if (!Rules::integer($value)) {
                    $this->addError($field, "The {$field} must be an integer.");
                }
                break;

            case 'in':
                $allowed = explode(',', $ruleValue);
                if (!Rules::in($value, $allowed)) {
                    $this->addError($field, "The {$field} must be one of: " . implode(', ', $allowed));
                }
                break;

            case 'date':
                if (!Rules::date($value)) {
                    $this->addError($field, "The {$field} must be a valid date (Y-m-d format).");
                }
                break;
        }
    }

    /**
     * Add error for field
     *
     * @param string $field
     * @param string $message
     * @return void
     */
    protected function addError(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = [];
        }
        $this->errors[$field][] = $message;
    }

    /**
     * Get validation errors
     *
     * @return array
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Get validated data
     *
     * @return array
     */
    public function validated(): array
    {
        return $this->validated;
    }

    /**
     * Check if validation failed
     *
     * @return bool
     */
    public function fails(): bool
    {
        return !empty($this->errors);
    }

    /**
     * Get nested value from data using dot notation
     *
     * @param string $field
     * @return mixed
     */
    protected function getNestedValue(string $field)
    {
        if (strpos($field, '.') === false) {
            return $this->data[$field] ?? null;
        }

        $keys = explode('.', $field);
        $value = $this->data;

        foreach ($keys as $key) {
            if (!is_array($value) || !isset($value[$key])) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * Set nested value in array using dot notation
     *
     * @param array &$array
     * @param string $field
     * @param mixed $value
     * @return void
     */
    protected function setNestedValue(array &$array, string $field, $value): void
    {
        if (strpos($field, '.') === false) {
            $array[$field] = $value;
            return;
        }

        $keys = explode('.', $field);
        $current = &$array;

        foreach ($keys as $key) {
            if (!isset($current[$key]) || !is_array($current[$key])) {
                $current[$key] = [];
            }
            $current = &$current[$key];
        }

        $current = $value;
    }
}

