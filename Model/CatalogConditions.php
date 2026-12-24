<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use KramKit\CheckoutFields\Model\ResourceModel\RuleProductsFactory;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;

class CatalogConditions
{
    public function __construct(
        private readonly RuleProductsFactory $products,
        private readonly EavConfig $eav
    ) {
    }

    public function context(array $fields, array $productIds, int $storeId): array
    {
        $needsCategories = false;
        $requestedAttributes = [];
        foreach ($fields as $field) {
            if (!$field['enabled']) {
                continue;
            }
            foreach ($field['conditions']['rules'] ?? [] as $group) {
                foreach ($group['rules'] as $rule) {
                    $needsCategories = $needsCategories || $rule['type'] === 'categories';
                    if ($rule['type'] === 'attribute') {
                        $requestedAttributes[$rule['code']] = true;
                    }
                }
            }
        }
        if (!$productIds || (!$needsCategories && !$requestedAttributes)) {
            return [];
        }

        $attributes = $requestedAttributes ? array_intersect_key(
            $this->eav->getEntityAttributes(Product::ENTITY),
            $requestedAttributes
        ) : [];
        if (!$needsCategories && !$attributes) {
            return [];
        }
        $products = $this->products->create();
        $products->setStoreId($storeId);
        $products->addIdFilter($productIds);
        $products->addAttributeToSelect(array_keys($attributes));
        $products->load();
        if ($needsCategories) {
            $products->addCategoryIds();
        }

        $categories = [];
        $values = [];
        foreach ($products as $product) {
            if ($needsCategories) {
                foreach ($product->getCategoryIds() as $category) {
                    $categories[$category] = true;
                }
            }
            foreach ($attributes as $code => $attribute) {
                $value = $product->getData($code);
                if (!is_scalar($value) || (string)$value === '') {
                    continue;
                }
                $raw = $attribute->getFrontendInput() === 'multiselect' ? explode(',', (string)$value) : [(string)$value];
                foreach ($raw as $part) {
                    $values[$code][$part] = true;
                }
            }
        }
        return [
            'categories' => array_map('strval', array_keys($categories)),
            'attributes' => array_map(static fn (array $entries) => array_map('strval', array_keys($entries)), $values),
        ];
    }
}
