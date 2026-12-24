<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Block\Adminhtml\Order;

use KramKit\CheckoutFields\Model\Admin\OrderEdits;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Sales\Model\Order;

class EditFields extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly OrderEdits $edits,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function order(): ?Order
    {
        $order = $this->registry->registry('current_order');

        return $order instanceof Order && $this->authorization->isAllowed('KramKit_CheckoutFields::answers')
            ? $order : null;
    }

    public function form(Order $order): array
    {
        if (!$this->authorization->isAllowed('KramKit_CheckoutFields::edit')) {
            return [];
        }
        return $this->edits->form($order);
    }

    public function history(Order $order): array
    {
        $page = filter_var($this->getRequest()->getParam('kramkit_history_page'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 2147483647],
        ]) ?: 1;

        return $this->edits->history((int)$order->getId(), $page) + ['page' => $page];
    }

    public function changes(array $entry): array
    {
        return $this->edits->changes($entry);
    }
}
