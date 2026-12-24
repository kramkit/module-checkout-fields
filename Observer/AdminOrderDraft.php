<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Observer;

use KramKit\CheckoutFields\Model\Admin\CreateAnswers;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;

class AdminOrderDraft implements ObserverInterface
{
    public function __construct(private readonly CreateAnswers $answers)
    {
    }

    public function execute(Observer $observer): void
    {
        $request = $observer->getEvent()->getRequest();
        if (!isset($request[CreateAnswers::POST_KEY]) || !$this->answers->canCreate()) {
            return;
        }
        $payload = $request[CreateAnswers::POST_KEY];
        $identity = $request[CreateAnswers::QUOTE_KEY] ?? null;
        if (!is_string($payload) || !is_string($identity)) {
            throw new LocalizedException(__('Check the format of your checkout answers.'));
        }
        $this->answers->capture($observer->getEvent()->getOrderCreateModel()->getQuote(), $identity, $payload);
    }
}
