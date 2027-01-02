<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Controller\File;

use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Files\Sanitizer;
use KramKit\CheckoutFields\Model\Files\Vault;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;

class Upload implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Validator $keys,
        private readonly JsonFactory $results,
        private readonly Session $session,
        private readonly Checkout $checkout,
        private readonly Vault $vault
    ) {
    }

    public function execute(): Json
    {
        $result = $this->results->create()->setHeader('Cache-Control', 'private, no-store', true);
        try {
            if (!$this->keys->validate($this->request)) {
                throw new LocalizedException(__('Refresh checkout and try again.'));
            }
            $quote = $this->session->getQuote();
            $code = $this->request->getPostValue('code');
            $file = $this->request->getFiles('file');
            if (!$quote->getId() || !$quote->getIsActive() || !$quote->getItemsCount()
                || !is_string($code) || !is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK
                || !is_string($file['tmp_name'] ?? null) || !is_string($file['name'] ?? null)
                || !is_int($file['size'] ?? null) || $file['size'] < 1 || $file['size'] > Sanitizer::MAX_BYTES
                || !is_uploaded_file($file['tmp_name'])
            ) {
                throw new LocalizedException(__('Check the file and cart. The upload limit is 2 MiB.'));
            }
            $form = $this->checkout->form($quote);
            $fields = array_column($form['fields'] ?? [], 'type', 'code');
            if (($fields[$code] ?? null) !== 'file') {
                throw new LocalizedException(__('Check the file and cart. The upload limit is 2 MiB.'));
            }
            $bytes = @file_get_contents($file['tmp_name'], false, null, 0, Sanitizer::MAX_BYTES + 1);
            if ($bytes === false || strlen($bytes) !== $file['size']) {
                throw new LocalizedException(__('Check the file and cart. The upload limit is 2 MiB.'));
            }
            $data = $this->vault->store($quote, $code, $file['name'], $bytes);
            return $result->setData(['success' => true] + $data);
        } catch (LocalizedException $error) {
            return $result->setHttpResponseCode(400)->setData(['success' => false, 'message' => $error->getMessage()]);
        }
    }
}
