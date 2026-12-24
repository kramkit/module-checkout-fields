<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Controller\Adminhtml\Order;

use KramKit\CheckoutFields\Model\Admin\OrderEdits;
use Magento\Backend\App\Action;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\User;
use Psr\Log\LoggerInterface;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_CheckoutFields::edit';

    public function __construct(
        Action\Context $context,
        private readonly Session $session,
        private readonly OrderEdits $orderEdits,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed()
            && $this->_authorization->isAllowed('KramKit_CheckoutFields::answers')
            && $this->_authorization->isAllowed('Magento_Sales::actions_view');
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $request = $this->getRequest();
        $orderId = filter_var($request->getPost('order_id'), FILTER_VALIDATE_INT, ['options' => [
            'min_range' => 1,
            'max_range' => 4294967295,
        ]]);
        if (!$orderId) {
            $this->messageManager->addErrorMessage(__('Select an order to edit its checkout fields.'));
            return $redirect->setPath('sales/order/index');
        }
        try {
            $user = $this->session->getUser();
            $revision = $request->getPost('revision');
            $payload = $request->getPost('answers');
            $reason = $request->getPost('reason');
            if (
                !$user instanceof User || !$user->getId() || !is_string($revision) ||
                !preg_match('/^[a-f0-9]{64}$/D', $revision) || !is_string($payload) || !is_string($reason)
            ) {
                throw new LocalizedException(__('Check the checkout field form and submit it again.'));
            }
            if ($this->orderEdits->update($orderId, $user, $revision, $payload, $reason)) {
                $this->messageManager->addSuccessMessage(__('The checkout field answers were saved.'));
            } else {
                $this->messageManager->addNoticeMessage(__('The checkout field answers are unchanged.'));
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->error('Could not save checkout field answers.', ['order_id' => $orderId]);
            $this->messageManager->addErrorMessage(__('The checkout field answers could not be saved.'));
        }

        return $redirect->setPath('sales/order/view', ['order_id' => $orderId]);
    }
}
