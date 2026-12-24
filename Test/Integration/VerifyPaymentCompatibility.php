<?php

declare(strict_types=1);

use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Records;
use KramKit\CheckoutFields\Observer\Submit;
use Magento\Framework\App\Area;
use Magento\Framework\App\AreaList;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\Data\PaymentExtensionFactory;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\Quote\PaymentFactory;
use Magento\Sales\Model\OrderFactory;

if (PHP_SAPI !== 'cli' || !is_file('app/bootstrap.php')) {
    exit("Run from the Magento root with Checkout Fields, PayPal, Braintree and Mollie installed.\n");
}

require 'app/bootstrap.php';
$services = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$services->get(State::class)->setAreaCode(Area::AREA_FRONTEND);
$services->get(AreaList::class)->getArea(Area::AREA_FRONTEND)->load(Area::PART_CONFIG);

$providers = [
    'paypal_express' => [Magento\Paypal\Model\Express::class, 'payer_id', 'payment-test-payer'],
    'braintree' => [Magento\Payment\Model\Method\Adapter::class, 'payment_method_nonce', 'payment-test-nonce'],
    'mollie_methods_ideal' => [Mollie\Payment\Model\Methods\Ideal::class, 'selected_issuer', 'payment-test-issuer'],
];
$checkout = $services->get(Checkout::class);
$submit = $services->get(Submit::class);
$records = $services->get(Records::class);

$assert = static function (bool $pass, string $message): void {
    if (!$pass) {
        throw new RuntimeException($message);
    }
};

foreach ($providers as $methodCode => [$providerClass, $providerKey, $providerValue]) {
    $quote = $services->get(QuoteFactory::class)->create();
    $quote->getShippingAddress()->setCountryId('US')->setShippingMethod('flatrate_flatrate');
    $quote->setBaseSubtotal(25.00)->setGrandTotal(30.00)->setBaseGrandTotal(30.00);
    $payment = $quote->getPayment()->setQuote($quote);
    $payment->setMethod($methodCode);
    $method = $payment->getMethodInstance();
    $assert($method instanceof $providerClass && $method->getCode() === $methodCode, 'Unexpected method model.');

    $code = 'delivery_note';
    $fixture = array_column($checkout->form($quote)['fields'] ?? [], null, 'code');
    $assert(!empty($fixture[$code]['required']), 'Enable the Checkout Fields examples/acceptance.json fixture.');
    $order = $services->get(OrderFactory::class)->create();
    $observer = new Observer(['event' => new Event(['quote' => $quote, 'order' => $order])]);
    try {
        $submit->execute($observer);
        throw new RuntimeException('Missing required answer accepted for ' . $methodCode);
    } catch (LocalizedException $exception) {
        $assert(str_contains($exception->getMessage(), $fixture[$code]['label']), 'Unexpected order validation error.');
    }

    $answer = 'Private order reference for ' . $methodCode;
    $payload = json_encode([$code => $answer], JSON_THROW_ON_ERROR);
    $extension = $services->get(PaymentExtensionFactory::class)->create();
    $extension->setAgreementIds(['12'])->setKramkitCheckoutFields($payload);
    $input = $services->get(PaymentFactory::class)->create();
    $input->setMethod($methodCode);
    $input->setExtensionAttributes($extension)->setAdditionalData([$providerKey => $providerValue]);

    // Inspect the native quote payment import after interception and before provider availability checks.
    // The real method assigns the normalized checkout payload without invoking a payment gateway.
    $guard = new class implements ManagerInterface {
        public ?DataObject $input = null;

        public function dispatch($eventName, array $data = [])
        {
            if ($eventName === 'sales_quote_payment_import_data_before') {
                $this->input = $data['input'];
                throw new LogicException('Stop before payment availability checks.');
            }
        }
    };
    (new ReflectionProperty($payment, '_eventManager'))->setValue($payment, $guard);
    try {
        $payment->importData($input->getData());
        throw new RuntimeException('Payment import did not stop at the offline boundary.');
    } catch (LogicException $exception) {
        $assert($guard->input instanceof DataObject, 'Payment import failed before the offline boundary.');
    }
    $imported = $guard->input->getAdditionalData();
    $assert($imported['extension_attributes']->getKramkitCheckoutFields() === null, 'Answer sent to payment method.');
    $assert($imported['extension_attributes']->getAgreementIds() === ['12'], 'Agreement IDs were changed.');
    $assert($extension->getKramkitCheckoutFields() === $payload, 'The caller’s extension object was mutated.');

    $method->assignData($guard->input);
    $additional = $payment->getAdditionalInformation();
    $assert(($additional[$providerKey] ?? null) === $providerValue, 'Provider data was changed for ' . $methodCode);
    $assert(!str_contains(json_encode($additional, JSON_THROW_ON_ERROR), $answer), 'Answer leaked into payment data.');

    $draft = $quote->getData(Records::DRAFT);
    $assert(is_string($draft) && !str_contains($draft, $answer), 'Checkout draft is missing or unencrypted.');
    $guard->input = null;
    try {
        $payment->importData(['method' => $methodCode, 'additional_data' => [$providerKey => $providerValue]]);
        throw new RuntimeException('Payment import did not stop at the offline boundary.');
    } catch (LogicException $exception) {
        $assert($guard->input instanceof DataObject, 'Payment retry failed before the offline boundary.');
    }
    $assert($quote->getData(Records::DRAFT) === $draft, 'A payment request without answers changed the draft.');
    $assert((float)$quote->getGrandTotal() === 30.0 && (float)$quote->getBaseGrandTotal() === 30.0,
        'Checkout Fields changed the quoted payment amount.');
    $submit->execute($observer);
    $rows = $records->rows($order, 'admin');
    $assert(count($rows) === 1 && $rows[0]['code'] === $code && $rows[0]['value'] === $answer,
        'The order snapshot did not retain the applicable answer.');
    echo "Verified {$methodCode} payment import, provider assignment and placement validation.\n";
}
