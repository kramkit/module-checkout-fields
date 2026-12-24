<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

class Conditions
{
    private const DYNAMIC = ['countries' => 'country', 'shipping' => 'shipping', 'payment' => 'payment'];

    /** Fold server-only predicates into the expression before returning any rules to a shopper. */
    public static function project(array $conditions, array $context, array $available): ?array
    {
        foreach (['groups' => 'values', 'skus' => 'values', 'minSubtotal' => 'value', 'cart' => 'value'] as $type => $key) {
            if (isset($conditions[$type]) && !self::matches(
                ['type' => $type, $key => $conditions[$type]],
                $context,
                []
            )) {
                return null;
            }
        }
        if (isset($conditions['parent']) && !isset($available[$conditions['parent']])) {
            return null;
        }
        $public = array_intersect_key($conditions, self::DYNAMIC + ['parent' => true, 'equals' => true]);
        if (!isset($conditions['rules'])) {
            return $public;
        }

        $groups = self::reduce(
            $conditions['match'],
            $conditions['rules'],
            static function (array $group) use ($context, $available): bool|array {
                $rules = self::reduce(
                    $group['match'],
                    $group['rules'],
                    static function (array $rule) use ($context, $available): bool|array {
                        if (isset(self::DYNAMIC[$rule['type']])) {
                            return $rule;
                        }
                        if ($rule['type'] === 'parent') {
                            return isset($available[$rule['field']]) ? $rule : false;
                        }
                        return self::matches($rule, $context, []);
                    }
                );
                return is_bool($rules) ? $rules : ['match' => $group['match'], 'rules' => $rules];
            }
        );
        if ($groups === false) {
            return null;
        }
        return $groups === true ? $public : $public + ['match' => $conditions['match'], 'rules' => $groups];
    }

    public static function visible(array $conditions, array $context, array $active): bool
    {
        foreach (self::DYNAMIC as $type => $key) {
            if (isset($conditions[$type]) && !in_array((string)($context[$key] ?? ''), $conditions[$type], true)) {
                return false;
            }
        }
        if (isset($conditions['parent']) && !self::matches(
            ['type' => 'parent', 'field' => $conditions['parent'], 'value' => $conditions['equals']],
            $context,
            $active
        )) {
            return false;
        }
        if (!isset($conditions['rules'])) {
            return true;
        }
        return self::reduce(
            $conditions['match'],
            $conditions['rules'],
            static fn (array $group) => self::reduce(
                $group['match'],
                $group['rules'],
                static fn (array $rule) => self::matches($rule, $context, $active)
            )
        );
    }

    private static function reduce(string $match, array $items, callable $project): bool|array
    {
        $all = $match === 'all';
        $remaining = [];
        foreach ($items as $item) {
            $result = $project($item);
            if ($result === !$all) {
                return $result;
            }
            if (is_array($result)) {
                $remaining[] = $result;
            }
        }
        return $remaining ?: $all;
    }

    private static function matches(array $rule, array $context, array $active): bool
    {
        $type = $rule['type'];
        if (isset(self::DYNAMIC[$type])) {
            return in_array((string)($context[self::DYNAMIC[$type]] ?? ''), $rule['values'], true);
        }
        return match ($type) {
            'groups' => in_array((string)($context['group'] ?? ''), $rule['values'], true),
            'skus', 'categories' => (bool)array_intersect($rule['values'], $context[$type] ?? []),
            'minSubtotal' => (float)($context['subtotal'] ?? 0) >= (float)$rule['value'],
            'cart' => $rule['value'] === 'any' || ($rule['value'] === 'virtual') === !empty($context['virtual']),
            'attribute' => (bool)array_intersect($rule['values'], $context['attributes'][$rule['code']] ?? []),
            'parent' => in_array($rule['value'], (array)($active[$rule['field']] ?? []), true),
            default => false,
        };
    }
}
