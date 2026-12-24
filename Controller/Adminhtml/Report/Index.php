<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Controller\Adminhtml\Report;

use KramKit\CheckoutFields\Model\Analytics;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_CheckoutFields::report';

    public function __construct(
        Action\Context $context,
        private readonly PageFactory $pages,
        private readonly Analytics $analytics,
        private readonly StoreManagerInterface $stores
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $page = $this->pages->create();
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend(__('Checkout field analytics'));
        $stores = $this->stores->getStores();
        $request = $this->getRequest();
        try {
            $store = (int)$request->getParam('store', 0);
            if ($store && !isset($stores[$store])) {
                throw new LocalizedException(__('Choose an available store view.'));
            }
            $data = $this->analytics->report(
                (string)$request->getParam('from', gmdate('Y-m-d', strtotime('-29 days'))),
                (string)$request->getParam('to', gmdate('Y-m-d')),
                $store
            );
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }
        $page->getLayout()->getBlock('kramkit.fields.analytics')->setData('report', $data)->setData('stores', $stores);
        return $page;
    }
}
