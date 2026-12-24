<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use KramKit\CheckoutFields\Model\Files\Vault;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;

class Checkout
{
    public function __construct(
        private readonly Config $config,
        private readonly Answers $answers,
        private readonly Records $records,
        private readonly CatalogConditions $catalogConditions,
        private readonly Vault $vault
    ) {
    }

    public function context(Quote $quote, ?array $fields = null): array
    {
        $virtual = (bool)$quote->isVirtual();
        $address = $virtual ? $quote->getBillingAddress() : $quote->getShippingAddress();
        $skus = [];
        $productIds = [];
        foreach ($quote->getAllItems() as $item) {
            $skus[] = (string)$item->getSku();
            if ($item->getProductId()) {
                $productIds[(int)$item->getProductId()] = true;
            }
        }
        return [
            'virtual' => $virtual,
            'group' => (string)(int)$quote->getCustomerGroupId(),
            'skus' => $skus,
            'subtotal' => (float)$quote->getBaseSubtotal(),
            'country' => (string)$address->getCountryId(),
            'shipping' => $virtual ? '' : (string)$address->getShippingMethod(),
            'payment' => (string)$quote->getPayment()->getMethod(),
        ] + $this->catalogConditions->context(
            $fields ?? $this->config->fields((int)$quote->getStoreId()),
            array_keys($productIds),
            (int)$quote->getStoreId()
        );
    }

    public function form(Quote $quote): array
    {
        $store = (int)$quote->getStoreId();
        $fields = $this->config->fields($store);
        if (!$fields) {
            return [];
        }
        $context = $this->context($quote, $fields);
        $eligible = $this->answers->eligible($fields, $context);
        if (!$eligible) {
            return [];
        }
        $values = $this->draft($quote, $fields);
        $saved = $this->vault->resolve($quote, $this->answers->snapshot($fields, $context, $values, false), false);
        $files = [];
        foreach ($saved as $row) {
            if ($row['type'] === 'file') {
                $files[$row['code']] = $row['display'];
            }
        }
        foreach ($eligible as &$field) {
            unset($field['customer'], $field['email'], $field['grid'], $field['documents'], $field['enabled']);
        }
        unset($field);
        return [
            'title' => $this->config->title($store),
            'fields' => $eligible,
            'values' => array_column($saved, 'value', 'code'),
            'files' => $files,
        ];
    }

    public function decode(string $payload): array
    {
        if (strlen($payload) <= 524288 && str_starts_with(ltrim($payload), '{')) {
            try {
                $object = json_decode($payload, false, 5, JSON_THROW_ON_ERROR);
                if (is_object($object) && count((array)$object) <= 40) {
                    return (array)$object;
                }
            } catch (\JsonException) {
                // Do not include shopper input in exception messages.
            }
        }
        throw new LocalizedException(__('Check the format of your checkout answers.'));
    }

    /** A submitted form replaces the previous draft, including explicitly cleared answers. */
    public function capture(Quote $quote, array $values, array $overrides = [], bool $strict = false): void
    {
        $fields = $this->config->fields((int)$quote->getStoreId());
        if (!$fields) {
            return;
        }
        $rows = $this->vault->resolve(
            $quote,
            $this->answers->snapshot($fields, $overrides + $this->context($quote, $fields), $values, $strict)
        );
        $quote->setData(Records::DRAFT, $rows ? $this->records->seal([
            'revision' => $this->revision($quote, $fields),
            'values' => array_column($rows, 'value', 'code'),
        ]) : null);
    }

    public function finalAnswers(Quote $quote): array
    {
        $fields = $this->config->fields((int)$quote->getStoreId());
        return $fields ? $this->vault->resolve(
            $quote,
            $this->answers->snapshot($fields, $this->context($quote, $fields), $this->draft($quote, $fields))
        ) : [];
    }

    private function draft(Quote $quote, array $fields): array
    {
        $draft = $this->records->read($quote->getData(Records::DRAFT));
        $revision = $draft['revision'] ?? '';
        if (!isset($draft['values']) || !is_array($draft['values'])) {
            return [];
        }
        if ($revision === $this->revision($quote, $fields)) {
            return $draft['values'];
        }
        // V1.0 omitted the documents flag when signing an otherwise identical configuration.
        foreach ($fields as &$field) {
            if (!empty($field['documents'])) {
                return [];
            }
            unset($field['documents']);
        }
        unset($field);
        return $revision === $this->revision($quote, $fields) ? $draft['values'] : [];
    }

    private function revision(Quote $quote, array $fields): string
    {
        return hash('sha256', json_encode([
            (int)$quote->getId(), (int)$quote->getStoreId(), (int)$quote->getCustomerId(), $fields,
        ], JSON_THROW_ON_ERROR));
    }
}
