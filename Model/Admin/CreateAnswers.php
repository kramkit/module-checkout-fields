<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Admin;

use KramKit\CheckoutFields\Model\Answers;
use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Config;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\AuthorizationInterface;
use Magento\Quote\Model\Quote;

class CreateAnswers
{
    public const POST_KEY = 'kramkit_checkout_fields_admin';
    public const QUOTE_KEY = 'kramkit_checkout_fields_admin_quote';

    public function __construct(
        private readonly Config $config,
        private readonly Checkout $checkout,
        private readonly Answers $answers,
        private readonly Records $records,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function canCreate(): bool
    {
        return $this->authorization->isAllowed('KramKit_CheckoutFields::answers')
            && $this->authorization->isAllowed('KramKit_CheckoutFields::edit');
    }

    private function definitions(Quote $quote): array
    {
        if (!$this->canCreate()) {
            return [];
        }

        return array_values(array_filter(
            $this->config->fields((int)$quote->getStoreId()),
            static fn (array $field): bool => $field['type'] !== 'file'
        ));
    }

    public function form(Quote $quote): array
    {
        $definitions = $this->definitions($quote);
        $context = $this->checkout->context($quote, $definitions);

        return [
            'title' => $this->config->title((int)$quote->getStoreId()),
            'fields' => $this->answers->eligible($definitions, $context),
            'values' => array_intersect_key($this->draft($quote), array_flip(array_column($definitions, 'code'))),
            'context' => $context,
            'identity' => $this->identity($quote),
            'has_fields' => (bool)$definitions,
        ];
    }

    public function capture(Quote $quote, string $identity, string $payload): void
    {
        $definitions = $this->definitions($quote);
        if (!$definitions || $identity !== $this->identity($quote)) {
            return;
        }
        $values = array_intersect_key($this->checkout->decode($payload), array_flip(array_column($definitions, 'code')));
        $quote->setData(Records::DRAFT, $values ? $this->records->seal([
            'admin' => $this->identity($quote),
            'values' => $values,
        ]) : null);
    }

    public function snapshot(Quote $quote): array
    {
        $definitions = $this->definitions($quote);
        if (!$definitions) {
            return [];
        }

        return $this->answers->snapshot(
            $definitions,
            $this->checkout->context($quote, $definitions),
            array_intersect_key($this->draft($quote), array_flip(array_column($definitions, 'code')))
        );
    }

    private function draft(Quote $quote): array
    {
        $draft = $this->records->read($quote->getData(Records::DRAFT));

        return ($draft['admin'] ?? null) === $this->identity($quote) ? $draft['values'] : [];
    }

    private function identity(Quote $quote): string
    {
        // A new customer can receive their ID after the draft has been saved and before the quote is submitted.
        return (int)$quote->getId() . ':' . (int)$quote->getStoreId();
    }
}
