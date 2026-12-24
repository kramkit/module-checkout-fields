<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Controller\Hyva;

use KramKit\CheckoutFields\Model\Answers;
use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Config;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\CartMutexInterface;
use Magento\Quote\Model\Quote;

class Fields implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly JsonFactory $json,
        private readonly Validator $formKey,
        private readonly Session $session,
        private readonly Checkout $checkout,
        private readonly Config $config,
        private readonly Answers $answers,
        private readonly CartRepositoryInterface $carts,
        private readonly CartMutexInterface $mutex
    ) {
    }

    public function execute(): Json
    {
        $result = $this->json->create();
        $result->setHeader('Cache-Control', 'no-store, private', true);
        try {
            if (!$this->formKey->validate($this->request)) {
                throw new LocalizedException(__('Your checkout session expired. Reload the page and try again.'));
            }
            $quote = $this->session->getQuote();
            if (!$quote->getId() || !$quote->getIsActive()) {
                throw new LocalizedException(__('Your cart is no longer available. Reload the page and try again.'));
            }
            $payload = $this->request->getPostValue('answers', '{}');
            $validate = $this->request->getPostValue('validate', '');
            if (!is_string($payload) || !is_string($validate)) {
                throw new LocalizedException(__('Check the format of your checkout answers.'));
            }
            $patch = $this->checkout->decode($payload);
            $update = fn (): array => $this->update($quote, $patch, explode(',', $validate));

            return $result->setData(['success' => true] + (
                $patch ? $this->mutex->execute((int)$quote->getId(), $update) : $update()
            ));
        } catch (LocalizedException $exception) {
            return $result->setData(['success' => false, 'message' => $exception->getMessage()]);
        }
    }

    private function update(Quote $quote, array $patch, array $validate): array
    {
        $form = $this->checkout->form($quote);
        $saved = $form['values'] ?? [];
        $patch = array_intersect_key($patch, array_flip(array_column($form['fields'] ?? [], 'code')));
        if ($patch) {
            $this->checkout->capture($quote, array_replace($saved, $patch));
            $form = $this->checkout->form($quote);
            if ($saved !== ($form['values'] ?? [])) {
                $this->carts->save($quote);
            }
        }

        $values = $form['values'] ?? [];
        $fields = $this->config->fields((int)$quote->getStoreId());
        $visible = $this->answers->visible($fields, $this->checkout->context($quote, $fields), $values);
        $errors = [];
        foreach ($visible as $field) {
            if ($field['required'] && in_array($field['position'], $validate, true) && !isset($values[$field['code']])) {
                $errors[$field['code']] = (string)__('Please complete the required field %1.', $field['label']);
            }
        }
        $visible = array_flip(array_column($visible, 'code'));

        return [
            'title' => $form['title'] ?? '',
            'fields' => array_values(array_filter(
                $form['fields'] ?? [],
                static fn (array $field): bool => isset($visible[$field['code']])
            )),
            'values' => $values,
            'files' => $form['files'] ?? [],
            'errors' => $errors,
        ];
    }
}
