<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Plugin;

use KramKit\CheckoutFields\Model\Checkout;
use Magento\Quote\Api\Data\PaymentExtensionInterface;
use Magento\Quote\Model\Quote\Payment as QuotePayment;

class Payment
{
    public function __construct(private readonly Checkout $checkout)
    {
    }

    /** Both payment-information and direct cart placement import their data here. */
    public function beforeImportData(QuotePayment $subject, array $data): ?array
    {
        $extension = $data['extension_attributes'] ?? null;
        if (!$extension instanceof PaymentExtensionInterface || $extension->getKramkitCheckoutFields() === null) {
            return null;
        }
        $this->checkout->capture(
            $subject->getQuote(),
            $this->checkout->decode($extension->getKramkitCheckoutFields()),
            ['payment' => (string)($data['method'] ?? '')]
        );
        // Keep shopper answers out of the payment processor's additional data.
        $data['extension_attributes'] = clone $extension;
        $data['extension_attributes']->setKramkitCheckoutFields(null);
        return [$data];
    }
}
