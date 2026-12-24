<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use Magento\Framework\Exception\LocalizedException;

class Answers
{
    public function eligible(array $fields, array $context): array
    {
        $result = [];
        $available = [];
        foreach ($fields as $field) {
            if (!$field['enabled']) {
                continue;
            }
            $public = Conditions::project($field['conditions'], $context, $available);
            if ($public === null) {
                continue;
            }
            $field['conditions'] = $public;
            if (!empty($context['virtual'])) {
                $field['position'] = 'payment';
            }
            $available[$field['code']] = true;
            $result[] = $field;
        }
        return $result;
    }

    public function visible(array $fields, array $context, array $values): array
    {
        $result = [];
        $active = [];
        foreach ($this->eligible($fields, $context) as $field) {
            if (!Conditions::visible($field['conditions'], $context, $active)) {
                continue;
            }
            $result[] = $field;
            if (array_key_exists($field['code'], $values)) {
                try {
                    $answer = $this->answer($field, $values[$field['code']]);
                } catch (LocalizedException) {
                    // Redisplay the form after a validation error without activating any dependent field.
                    continue;
                }
                if ($answer !== null) {
                    $active[$field['code']] = $answer;
                }
            }
        }
        return $result;
    }

    public function snapshot(array $fields, array $context, array $values, bool $strict = true): array
    {
        $known = array_fill_keys(array_column($fields, 'code'), true);
        foreach ($values as $code => $_) {
            if (!is_string($code) || !isset($known[$code])) {
                throw new LocalizedException(__('An unknown checkout field was submitted.'));
            }
        }
        $result = [];
        $active = [];
        foreach ($this->eligible($fields, $context) as $field) {
            if (!Conditions::visible($field['conditions'], $context, $active)) {
                continue;
            }
            $answer = array_key_exists($field['code'], $values) ? $this->answer($field, $values[$field['code']]) : null;
            if ($answer === null) {
                if ($strict && $field['required']) {
                    throw new LocalizedException(__('Please complete the required field %1.', $field['label']));
                }
                continue;
            }
            $active[$field['code']] = $answer;
            $display = $field['type'] === 'file' ? '' : $answer;
            if ($field['type'] === 'checkbox') {
                $display = (string)__('Yes');
            }
            if (in_array($field['type'], ['select', 'radio', 'multiselect'], true)) {
                $labels = array_column($field['options'], 'label', 'value');
                $display = is_array($answer) ? array_map(static fn($v) => $labels[$v], $answer) : $labels[$answer];
            }
            $result[] = [
                'code' => $field['code'],
                'label' => $field['label'],
                'type' => $field['type'],
                'value' => $answer,
                'display' => $display,
                'customer' => $field['customer'],
                'email' => $field['email'],
                'grid' => $field['grid'],
                'documents' => $field['documents'] ?? false,
            ];
        }
        return $result;
    }

    private function answer(array $field, mixed $value): string|array|null
    {
        $type = $field['type'];
        if ($type === 'file') {
            if ($value === '') {
                return null;
            }
            if (!is_string($value) || !preg_match('/^[a-f0-9]{64}$/D', $value)) {
                $this->fail($field);
            }
            return $value;
        }
        if ($type === 'multiselect') {
            if (
                !is_array($value)
                || !array_is_list($value)
                || count($value) > count($field['options'])
            ) {
                $this->fail($field);
            }
            if (!$value) {
                return null;
            }
            $allowed = array_column($field['options'], 'value');
            $seen = [];
            foreach ($value as $v) {
                if (
                    !is_string($v)
                    || !in_array($v, $allowed, true)
                    || in_array($v, $seen, true)
                ) {
                    $this->fail($field);
                }
                $seen[] = $v;
            }
            return $seen;
        }
        if (
            !is_string($value)
                || !mb_check_encoding($value, 'UTF-8')
                || (!in_array($type, ['radio', 'select'], true) && mb_strlen($value, 'UTF-8') > $field['maxLength'])
                || preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $value)
        ) {
            $this->fail($field);
        }
        if ($type === 'checkbox') {
            if ($value === '' || $value === '0') {
                return null;
            }
            if ($value !== '1') {
                $this->fail($field);
            }
            return '1';
        }
        if (trim($value) === '') {
            return null;
        }
        if (
            in_array($type, ['select', 'radio'], true)
            && !in_array($value, array_column($field['options'], 'value'), true)
        ) {
            $this->fail($field);
        }
        if ($type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->fail($field);
        }
        if (
            $type === 'tel' && (!preg_match('/^[+0-9 ()\.\-]{1,50}$/D', $value)
                || !preg_match('/[0-9]/', $value))
        ) {
            $this->fail($field);
        }
        if ($type === 'number' && !preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $value)) {
            $this->fail($field);
        }
        if ($type === 'date') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (
                !$date || str_starts_with($value, '0000-')
                || $date->format('Y-m-d') !== $value
            ) {
                $this->fail($field);
            }
        }
        return $value;
    }

    private function fail(array $field): never
    {
        throw new LocalizedException(__('Check the value for %1.', $field['label']));
    }
}
