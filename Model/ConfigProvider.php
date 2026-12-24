<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Checkout\Model\Session;

class ConfigProvider implements ConfigProviderInterface
{
    public function __construct(
        private readonly Session $session,
        private readonly Config $config,
        private readonly Checkout $checkout
    ) {
    }

    public function getConfig(): array
    {
        if (!$this->config->enabled()) {
            return [];
        }
        $form = $this->checkout->form($this->session->getQuote());
        return $form ? ['kramkitCheckoutFields' => $form] : [];
    }
}
