<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Plugin;

use KramKit\CheckoutFields\Model\Checkout;
use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Checkout\Api\ShippingInformationManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;

class Shipping
{
    public function __construct(
        private readonly CartRepositoryInterface $carts,
        private readonly Checkout $checkout
    ) {
    }

    public function beforeSaveAddressInformation(
        ShippingInformationManagementInterface $subject,
        $cartId,
        ShippingInformationInterface $addressInformation
    ): void {
        $json = $addressInformation->getExtensionAttributes()?->getKramkitCheckoutFields();
        if ($json === null) {
            return;
        }
        $quote = $this->carts->getActive($cartId);
        $this->checkout->capture($quote, $this->checkout->decode($json), [
            'country' => (string)$addressInformation->getShippingAddress()?->getCountryId(),
            'shipping' => $addressInformation->getShippingCarrierCode()
                . '_' . $addressInformation->getShippingMethodCode(),
        ]);
    }
}
