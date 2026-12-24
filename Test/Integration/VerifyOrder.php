<?php

declare(strict_types=1);

use KramKit\CheckoutFields\Api\OrderAnswersInterface;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Sales\Api\OrderRepositoryInterface;

if (PHP_SAPI !== 'cli' || !ctype_digit($argv[1] ?? '') || !is_file('app/bootstrap.php')) {
    exit("Run from the Magento root with the order entity ID from the acceptance fixture.\n");
}
require 'app/bootstrap.php';
$services = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$services->get(State::class)->setAreaCode(Area::AREA_FRONTEND);
$orderId = (int)$argv[1];
$order = $services->get(OrderRepositoryInterface::class)->get($orderId);
$records = $services->get(Records::class);
$api = $services->get(OrderAnswersInterface::class);
$check = static function (bool $pass, string $message): void {
    if (!$pass) {
        throw new RuntimeException($message);
    }
};
foreach ([
    'admin' => ['delivery_note', 'gift', 'greeting', 'wrap', 'reference'],
    'customer' => ['gift', 'greeting', 'wrap'],
    'email' => ['greeting'],
] as $channel => $expected) {
    $check(array_column($records->rows($order, $channel), 'code') === $expected, 'Unexpected fields for ' . $channel);
}
$rows = $api->get($orderId);
$check($rows[3]->getValues() === ['blue'] && $rows[3]->getDisplay() === 'Ocean blue', 'Option snapshot mismatch.');
$check(!str_contains($order->getData(Records::ANSWERS), 'Ocean blue'), 'Order record must be encrypted.');
$resource = $services->get(ResourceConnection::class);
$db = $resource->getConnection();
$summary = $db->fetchOne(
    $db->select()->from($resource->getTableName('sales_order_grid'), Records::SUMMARY)->where('entity_id = ?', $orderId)
);
$expected = 'Delivery note — ' . $rows[0]->getDisplay() . ' | Gift wrap — Ocean blue';
$check($summary === preg_replace('/\s+/u', ' ', $expected), 'Unexpected grid summary. Check the grid refresh job.');
$draft = $db->fetchOne(
    $db->select()->from($resource->getTableName('quote'), Records::DRAFT)->where('entity_id = ?', $order->getQuoteId())
);
$check(!$draft, 'A submitted cart still has a field draft.');
echo "Verified encrypted order answers, service contract, visibility, grid and draft cleanup.\n";
