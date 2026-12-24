<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Observer;

use KramKit\CheckoutFields\Model\Files\Vault;
use KramKit\CheckoutFields\Model\Projection;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class ProjectOrder implements ObserverInterface
{
    public function __construct(
        private readonly Records $records,
        private readonly Projection $projection,
        private readonly Vault $vault
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        if (!$order->getData(Records::ANSWERS) || !$order->dataHasChangedFor(Records::ANSWERS)) {
            return;
        }
        $rows = $this->records->rows($order, 'admin');
        foreach ($rows as $row) {
            if ($row['type'] === 'file') {
                $this->vault->claim($order, $row);
            }
        }
        $this->projection->replace((int)$order->getId(), (int)$order->getStoreId(), $rows);
    }
}
