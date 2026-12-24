<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Observer;

use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class Submit implements ObserverInterface
{
    public function __construct(
        private readonly Checkout $checkout,
        private readonly Records $records,
        private readonly State $state
    ) {
    }

    public function execute(Observer $observer): void
    {
        $quote = $observer->getEvent()->getQuote();
        if ($quote->getIsMultiShipping() || $this->state->getAreaCode() === Area::AREA_ADMINHTML) {
            return;
        }
        $this->records->attach($observer->getEvent()->getOrder(), $this->checkout->finalAnswers($quote));
    }
}
