<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Block;

use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Sales\Model\Order;

class OrderFields extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly Registry $registry,
        private readonly Records $records,
        private readonly AuthorizationInterface $authorization,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function canDownload(): bool
    {
        return $this->getArea() === 'adminhtml'
            && $this->authorization->isAllowed('KramKit_CheckoutFields::answers')
            && $this->authorization->isAllowed('KramKit_CheckoutFields::download')
            && $this->authorization->isAllowed('Magento_Sales::actions_view');
    }

    public function downloadUrl(string $code): string
    {
        return $this->getUrl('kramkitfields/file/download', [
            'order_id' => (int)$this->registry->registry('current_order')->getId(), 'code' => $code,
        ]);
    }

    public function rows(): array
    {
        $order = $this->registry->registry('current_order');
        if (!$order instanceof Order) {
            return [];
        }
        $admin = $this->getArea() === 'adminhtml';
        if ($admin && !$this->authorization->isAllowed('KramKit_CheckoutFields::answers')) {
            return [];
        }
        return $this->records->rows($order, $admin ? 'admin' : 'customer');
    }
}
