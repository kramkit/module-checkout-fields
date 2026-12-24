<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Block\Adminhtml\Order;

use KramKit\CheckoutFields\Model\Admin\CreateAnswers;
use Magento\Backend\Model\Session\Quote;
use Magento\Framework\View\Element\Template;

class CreateFields extends Template
{
    protected $_template = 'KramKit_CheckoutFields::order/create.phtml';

    public function __construct(
        Template\Context $context,
        private readonly Quote $session,
        private readonly CreateAnswers $answers,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function form(): array
    {
        if (!$this->answers->canCreate() || !$this->session->getStoreId()) {
            return ['fields' => [], 'values' => [], 'context' => []];
        }

        return $this->answers->form($this->session->getQuote());
    }
}
