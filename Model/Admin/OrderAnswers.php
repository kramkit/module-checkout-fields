<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Admin;

use KramKit\CheckoutFields\Model\Answers;
use KramKit\CheckoutFields\Model\CatalogConditions;
use KramKit\CheckoutFields\Model\Config;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;

class OrderAnswers
{
    public function __construct(
        private readonly Config $config,
        private readonly CatalogConditions $catalog,
        private readonly Answers $answers
    ) {
    }

    public function form(Order $order, array $before): array
    {
        $fields = $this->editable($order, $before);
        $context = $this->context($order, $fields);

        return [
            'fields' => $this->answers->eligible($fields, $context),
            'values' => array_intersect_key(array_column($before, 'value', 'code'), array_flip(array_column(
                $fields,
                'code'
            ))),
            'context' => $context,
        ];
    }

    public function replace(Order $order, array $before, array $values): array
    {
        $fields = $this->editable($order, $before);
        $context = $this->context($order, $fields);
        $priorValues = array_column($before, 'value', 'code');
        $active = array_flip(array_column($this->answers->visible($fields, $context, $priorValues), 'code'));
        $changes = array_column($this->answers->snapshot($fields, $context, $values), null, 'code');
        $result = [];
        foreach ($before as $row) {
            $code = $row['code'];
            if (isset($changes[$code])) {
                if ($changes[$code]['value'] !== $row['value']) {
                    $row['value'] = $changes[$code]['value'];
                    $row['display'] = $changes[$code]['display'];
                }
                $result[] = $row;
                unset($changes[$code]);
            } elseif (!isset($active[$code])) {
                $result[] = $row;
            }
        }

        return array_merge($result, array_values($changes));
    }

    private function editable(Order $order, array $before): array
    {
        $old = array_column($before, null, 'code');
        return array_values(array_filter(
            $this->config->fields((int)$order->getStoreId()),
            function (array $field) use ($old): bool {
                if ($field['type'] === 'file') {
                    return false;
                }
                $row = $old[$field['code']] ?? null;
                if ($row === null) {
                    return true;
                }
                if ($row['type'] !== $field['type']) {
                    return false;
                }
                // A changed field type, choice list or validation rule can make an old answer read-only.
                $field['conditions'] = [];
                $field['enabled'] = true;
                try {
                    return (bool)$this->answers->snapshot([$field], [], [$field['code'] => $row['value']], false);
                } catch (LocalizedException) {
                    return false;
                }
            }
        ));
    }

    private function context(Order $order, array $fields): array
    {
        $virtual = (bool)$order->getIsVirtual();
        $address = $virtual ? $order->getBillingAddress() : $order->getShippingAddress();
        $skus = [];
        $productIds = [];
        foreach ($order->getAllItems() as $item) {
            $skus[] = (string)$item->getSku();
            $productIds[] = (int)$item->getProductId();
        }

        return [
            'virtual' => $virtual,
            'group' => (string)(int)$order->getCustomerGroupId(),
            'skus' => $skus,
            'subtotal' => (float)$order->getBaseSubtotal(),
            'country' => (string)$address?->getCountryId(),
            'shipping' => $virtual ? '' : (string)$order->getShippingMethod(),
            'payment' => (string)$order->getPayment()?->getMethod(),
        ] + $this->catalog->context($fields, $productIds, (int)$order->getStoreId());
    }
}
