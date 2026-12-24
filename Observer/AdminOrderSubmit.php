<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Observer;

use KramKit\CheckoutFields\Model\Admin\CreateAnswers;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class AdminOrderSubmit implements ObserverInterface
{
    public function __construct(
        private readonly CreateAnswers $answers,
        private readonly Records $records
    ) {
    }

    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $rows = $this->answers->snapshot($event->getQuote());
        if ($rows) {
            $this->records->attach($event->getOrder(), $rows);
        }
    }
}
