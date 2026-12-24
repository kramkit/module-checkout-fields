<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const PREFIX = 'kramkit_checkoutfields/general/';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly Definitions $definitions
    ) {
    }

    public function enabled(?int $storeId = null): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'enabled', ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function fields(int $storeId): array
    {
        if (!$this->enabled($storeId)) {
            return [];
        }
        return $this->definitions->parse($this->value('fields', $storeId));
    }

    public function title(int $storeId): string
    {
        $title = trim(strip_tags($this->value('title', $storeId)));
        return $title === '' ? (string)__('Additional order details') : mb_substr($title, 0, 120);
    }

    private function value(string $key, int $storeId): string
    {
        return (string)$this->config->getValue(self::PREFIX . $key, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
