<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Resolver;

use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Model\Order;

class CustomerAnswers implements ResolverInterface
{
    public function __construct(private readonly Records $records)
    {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $order = $value['model'] ?? null;
        if (
            !$order instanceof Order || !$context->getUserId()
            || (int)$order->getCustomerId() !== (int)$context->getUserId()
        ) {
            return [];
        }
        return array_map(static fn (array $row) => [
            'code' => $row['code'],
            'label' => $row['label'],
            'display' => Records::display($row),
        ], $this->records->rows($order, 'customer'));
    }
}
