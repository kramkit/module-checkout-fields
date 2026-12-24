<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Observer;

use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class ClearDraft implements ObserverInterface
{
    public function execute(Observer $observer): void
    {
        $quote = $observer->getEvent()->getQuote();
        if ($quote->getData(Records::DRAFT)) {
            $quote->setData(Records::DRAFT, null);
        }
    }
}
