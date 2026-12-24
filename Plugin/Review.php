<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Plugin;

use KramKit\CheckoutFields\Model\Answers;
use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Config;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Template;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;

/** Optional server-rendered checkout. Keep answers separate from its customer note. */
class Review
{
    public function __construct(
        private readonly Http $request,
        private readonly Checkout $checkout,
        private readonly Config $config,
        private readonly Answers $answers,
        private readonly CartRepositoryInterface $carts
    ) {
    }

    public function afterPart(object $subject, string $html, string $name): string
    {
        if ($name === 'form' && $this->config->enabled()) {
            $src = $subject->getViewFileUrl('KramKit_CheckoutFields::js/review-upload.js');
            return $html . '<script defer src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"></script>';
        }
        if (!in_array($name, ['questions', 'review'], true)) {
            return $html;
        }
        $quote = $subject->quote();
        $payment = $quote->getPayment()->getMethod();
        $redirect = !empty($subject->getData('state')['methods'][$payment]['before_order']);
        if (($name === 'review') !== $redirect) {
            return $html;
        }
        $fields = $this->config->fields((int)$quote->getStoreId());
        if (!$fields) {
            return $html;
        }
        $form = $this->checkout->form($quote);
        $values = $this->request->getPostValue('kk_fields_present')
            ? $this->posted() : ($form['values'] ?? []);
        $conditions = array_column($fields, 'conditions');
        $parents = array_column($conditions, 'parent') ?: array_column($conditions, 'rules');
        $active = $this->answers->visible($fields, $this->checkout->context($quote), $values);
        if (!$active) {
            return $html;
        }
        $block = $subject->getLayout()->createBlock(Template::class);
        $block->setTemplate('KramKit_CheckoutFields::review.phtml')->addData([
            'fields' => $active,
            'values' => $values,
            'files' => $form['files'] ?? [],
            'title' => $form['title'],
            'has_dependencies' => (bool)$parents,
        ]);
        return $redirect ? $block->toHtml() . $html : $html . $block->toHtml();
    }

    public function beforePlace(object $subject, Quote $quote): void
    {
        if (!$this->config->fields((int)$quote->getStoreId())) {
            return;
        }
        $this->checkout->capture($quote, $this->posted(), [], true);
        $this->carts->save($quote);
    }

    private function posted(): array
    {
        $values = $this->request->getPostValue('kk_fields');
        return is_array($values) ? $values : [];
    }
}
