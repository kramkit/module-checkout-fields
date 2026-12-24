<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use Magento\Framework\Exception\LocalizedException;

class Schema
{
    private int $row = 0;
    private string $section = '';

    private const TYPES = [
        'text', 'textarea', 'email', 'tel', 'number', 'date', 'select', 'radio', 'multiselect', 'checkbox', 'file',
    ];
    private const FLAGS = [
        'enabled' => true, 'required' => false, 'customer' => false, 'email' => false, 'grid' => false,
        'documents' => false,
    ];
    private const KEYS = [
        'code', 'label', 'type', 'required', 'enabled', 'customer', 'email', 'grid', 'documents', 'position',
        'hint', 'placeholder', 'maxLength', 'options', 'conditions',
    ];
    private const CONDITIONS = [
        'countries', 'shipping', 'payment', 'groups', 'skus', 'minSubtotal', 'cart', 'parent', 'equals', 'match', 'rules',
    ];
    private const CHOICES = ['select', 'radio', 'multiselect'];

    public function normalize(array $fields): array
    {
        $this->row = 0;
        if (count($fields) > 40 || !array_is_list($fields)) {
            throw new LocalizedException(__('Checkout fields must be an ordered list of at most 40 fields.'));
        }
        $result = [];
        $seen = [];
        foreach ($fields as $index => $field) {
            $this->row = $index + 1;
            $this->section = (string) __('field keys');
            if (!is_array($field) || array_diff(array_keys($field), self::KEYS)) {
                $this->fail();
            }
            $this->section = (string) __('field code and type');
            $code = $field['code'] ?? null;
            $type = $field['type'] ?? null;
            if (
                !is_string($code)
                || !preg_match('/^[a-z][a-z0-9_]{0,47}$/D', $code)
                || isset($seen[$code])
                || in_array($code, ['constructor', 'prototype'], true)
                || !is_string($type)
                || !in_array($type, self::TYPES, true)
            ) {
                $this->fail();
            }
            $this->section = (string) __('label');
            $item = ['code' => $code, 'label' => $this->plain($field['label'] ?? null, 255, false), 'type' => $type];
            $this->section = (string) __('field flags');
            foreach (self::FLAGS as $key => $default) {
                $item[$key] = array_key_exists($key, $field) ? $field[$key] : $default;
                if (!is_bool($item[$key])) {
                    $this->fail();
                }
            }
            if ($type === 'file' && ($item['customer'] || $item['email'] || $item['grid'] || $item['documents'])) {
                $this->fail();
            }
            $this->section = (string) __('position');
            $item['position'] = array_key_exists('position', $field) ? $field['position'] : 'payment';
            if (!in_array($item['position'], ['shipping', 'payment'], true)) {
                $this->fail();
            }
            $this->section = (string) __('hint or placeholder');
            foreach (['hint', 'placeholder'] as $key) {
                $item[$key] = $this->plain(array_key_exists($key, $field) ? $field[$key] : '', 1000);
            }
            $this->section = (string) __('maximum length');
            $defaultLength = $type === 'textarea' ? 1000 : 255;
            $item['maxLength'] = array_key_exists('maxLength', $field) ? $field['maxLength'] : $defaultLength;
            if (
                !is_int($item['maxLength'])
                || $item['maxLength'] < 1
                || $item['maxLength'] > 2000
            ) {
                $this->fail();
            }
            $this->section = (string) __('options');
            $options = array_key_exists('options', $field) ? $field['options'] : [];
            if (
                !is_array($options)
                || !array_is_list($options)
                || count($options) > 100
                || (in_array($type, self::CHOICES, true) && !$options)
                || (!in_array($type, self::CHOICES, true) && $options)
            ) {
                $this->fail();
            }
            $item['options'] = [];
            $optionValues = [];
            foreach ($options as $option) {
                if (
                    !is_array($option)
                    || array_diff(array_keys($option), ['value', 'label'])
                    || !array_key_exists('value', $option)
                    || !array_key_exists('label', $option)
                ) {
                    $this->fail();
                }
                $value = $this->plain($option['value'], 255, false);
                if (in_array($value, $optionValues, true)) {
                    $this->fail();
                }
                $optionValues[] = $value;
                $item['options'][] = ['value' => $value, 'label' => $this->plain($option['label'], 255, false)];
            }
            $conditions = $this->conditions($field, $item, $seen);
            $item['conditions'] = $conditions;
            $result[] = $item;
            $seen[$code] = $item;
        }
        return $result;
    }

    private function conditions(array $field, array $item, array $seen): array
    {
        $this->section = (string) __('conditions and dependencies');
        $conditions = array_key_exists('conditions', $field) ? $field['conditions'] : [];
        if (!is_array($conditions) || array_diff(array_keys($conditions), self::CONDITIONS)) {
            $this->fail();
        }
        if (array_key_exists('rules', $conditions) || array_key_exists('match', $conditions)) {
            if (!array_key_exists('match', $conditions)) {
                $conditions['match'] = 'all';
            }
            $rules = $this->ruleGroups($conditions, $item, $seen);
            $match = $conditions['match'];
            unset($conditions['match'], $conditions['rules']);
            if ($rules) {
                $conditions += ['match' => $match, 'rules' => $rules];
            }
        }
        foreach ($conditions as $key => $value) {
            if ($value === [] || $value === '') {
                unset($conditions[$key]);
            }
        }
        foreach (['countries', 'shipping', 'payment', 'groups', 'skus'] as $key) {
            if (!array_key_exists($key, $conditions)) {
                continue;
            }
            $this->validateList($key, $conditions[$key]);
        }
        foreach (['minSubtotal', 'cart'] as $key) {
            if (array_key_exists($key, $conditions)) {
                $this->validateScalar($key, $conditions[$key]);
            }
        }
        if ($item['position'] === 'shipping' && isset($conditions['payment'])) {
            $this->fail();
        }
        if (array_key_exists('parent', $conditions) !== array_key_exists('equals', $conditions)) {
            $this->fail();
        }
        if (array_key_exists('parent', $conditions)) {
            $this->validateParent($conditions['parent'], $conditions['equals'], $item, $seen);
        }
        return $conditions;
    }

    private function ruleGroups(array $conditions, array $item, array $seen): array
    {
        $groups = $conditions['rules'] ?? null;
        if (
            !in_array($conditions['match'], ['all', 'any'], true)
            || !is_array($groups)
            || !array_is_list($groups)
            || count($groups) > 12
        ) {
            $this->fail();
        }
        $result = [];
        foreach ($groups as $group) {
            if (
                !is_array($group)
                || array_diff(array_keys($group), ['match', 'rules'])
                || !in_array($group['match'] ?? null, ['all', 'any'], true)
                || !is_array($group['rules'] ?? null)
                || !array_is_list($group['rules'])
                || !$group['rules']
                || count($group['rules']) > 12
            ) {
                $this->fail();
            }
            $result[] = [
                'match' => $group['match'],
                'rules' => array_map(fn ($rule) => $this->rule($rule, $item, $seen), $group['rules']),
            ];
        }
        return $result;
    }

    private function rule(mixed $rule, array $item, array $seen): array
    {
        $type = is_array($rule) ? ($rule['type'] ?? null) : null;
        $keys = match ($type) {
            'countries', 'shipping', 'payment', 'groups', 'skus', 'categories' => ['values'],
            'minSubtotal', 'cart' => ['value'],
            'parent' => ['field', 'value'],
            'attribute' => ['code', 'values'],
            default => $this->fail(),
        };
        if (count($rule) !== count($keys) + 1 || array_diff($keys, array_keys($rule))) {
            $this->fail();
        }
        if ($type === 'payment' && $item['position'] === 'shipping') {
            $this->fail();
        }
        if (array_key_exists('values', $rule)) {
            $this->validateList($type, $rule['values']);
        }
        if ($type === 'attribute' && (
            !is_string($rule['code']) || !preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $rule['code'])
        )) {
            $this->fail();
        }
        if ($type === 'parent') {
            $this->validateParent($rule['field'], $rule['value'], $item, $seen);
        }
        if (in_array($type, ['cart', 'minSubtotal'], true)) {
            $this->validateScalar($type, $rule['value']);
        }
        $normalized = ['type' => $type];
        foreach ($keys as $key) {
            $normalized[$key] = $rule[$key];
        }
        return $normalized;
    }

    private function validateList(string $key, mixed $values): void
    {
        if (!is_array($values) || !array_is_list($values) || !$values || count($values) > 100) {
            $this->fail();
        }
        foreach ($values as $value) {
            $value = $this->plain($value, 255, false);
            if (
                ($key === 'countries' && !preg_match('/^[A-Z]{2}$/D', $value))
                || ($key === 'groups' && !preg_match('/^[0-9]+$/D', $value))
                || ($key === 'categories' && !preg_match('/^[1-9][0-9]{0,9}$/D', $value))
                || (in_array($key, ['shipping', 'payment'], true) && !preg_match('/^[a-zA-Z0-9_.-]+$/D', $value))
            ) {
                $this->fail();
            }
        }
        if (count(array_unique($values, SORT_STRING)) !== count($values)) {
            $this->fail();
        }
    }

    private function validateScalar(string $key, mixed $value): void
    {
        if (
            ($key === 'minSubtotal' && (!is_string($value)
                || !preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/D', $value)))
            || ($key === 'cart' && !in_array($value, ['any', 'physical', 'virtual'], true))
        ) {
            $this->fail();
        }
    }

    private function validateParent(mixed $parent, mixed $equals, array $item, array $seen): void
    {
        if (!is_string($parent) || !isset($seen[$parent]) || !is_string($equals)) {
            $this->fail();
        }
        $source = $seen[$parent];
        if (
            !in_array($source['type'], array_merge(self::CHOICES, ['checkbox']), true)
            || ($item['position'] === 'shipping' && $source['position'] === 'payment')
        ) {
            $this->fail();
        }
        $allowed = $source['type'] === 'checkbox' ? ['1'] : array_column($source['options'], 'value');
        if (!in_array($equals, $allowed, true)) {
            $this->fail();
        }
    }

    private function plain(mixed $value, int $max, bool $empty = true): string
    {
        if (
            !is_string($value)
                || !mb_check_encoding($value, 'UTF-8')
                || mb_strlen($value, 'UTF-8') > $max
                || (!$empty && trim($value) === '')
                || preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $value)
        ) {
            $this->fail();
        }
        return $value;
    }

    private function fail(): never
    {
        throw new LocalizedException(__('Check %1 in checkout field row %2.', $this->section, $this->row));
    }
}
