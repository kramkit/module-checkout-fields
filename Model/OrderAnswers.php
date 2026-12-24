<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use KramKit\CheckoutFields\Api\OrderAnswersInterface;
use Magento\Sales\Api\OrderRepositoryInterface;

class OrderAnswers implements OrderAnswersInterface
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly Records $records
    ) {
    }

    public function get(int $orderId): array
    {
        $order = $this->orders->get($orderId);
        return array_map(static fn (array $row) => new Answer($row), $this->records->rows($order, 'admin'));
    }
}
