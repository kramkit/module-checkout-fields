<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Controller\Adminhtml\File;

use KramKit\CheckoutFields\Model\Files\Vault;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Exception\LocalizedException;

class Download extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_CheckoutFields::download';

    public function __construct(Action\Context $context, private readonly Vault $vault, private readonly RawFactory $raw)
    {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('KramKit_CheckoutFields::answers')
            && $this->_authorization->isAllowed('Magento_Sales::actions_view');
    }

    public function execute()
    {
        $result = $this->raw->create()->setHeader('Cache-Control', 'private, no-store', true);
        try {
            $file = $this->vault->download((int)$this->getRequest()->getParam('order_id'),
                (string)$this->getRequest()->getParam('code'));
        } catch (LocalizedException) {
            return $result->setHttpResponseCode(404)->setContents('');
        }
        $disposition = "attachment; filename=\"attachment." . pathinfo($file['name'], PATHINFO_EXTENSION)
            . "\"; filename*=UTF-8''" . rawurlencode($file['name']);
        return $result->setHeader('Content-Type', 'application/octet-stream', true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setHeader('Content-Disposition', $disposition, true)->setContents($file['bytes']);
    }
}
