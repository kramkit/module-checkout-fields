<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Resolver;

use KramKit\CheckoutFields\Model\Checkout;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class CartFields implements ResolverInterface
{
    public function __construct(private readonly Checkout $checkout)
    {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $form = $this->checkout->form($value['model']);
        $rows = [];
        foreach ($form['fields'] ?? [] as $definition) {
            $definition['max_length'] = $definition['maxLength'];
            $definition['values'] = (array)($form['values'][$definition['code']] ?? []);
            $definition['file_name'] = $form['files'][$definition['code']] ?? null;
            $rows[] = $definition;
        }
        return $rows;
    }
}
