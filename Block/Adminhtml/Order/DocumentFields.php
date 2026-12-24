<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Block\Adminhtml\Order;

use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;

class DocumentFields extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly Records $records,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function rows(): array
    {
        if (!$this->authorization->isAllowed('KramKit_CheckoutFields::answers')) {
            return [];
        }
        $document = $this->registry->registry((string)$this->getData('registry_key'));
        if (!$document instanceof Invoice && !$document instanceof Shipment && !$document instanceof Creditmemo) {
            return [];
        }
        $order = $document->getOrder();

        return $order instanceof Order ? $this->records->rows($order, 'documents') : [];
    }
}
