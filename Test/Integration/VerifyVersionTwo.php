<?php

declare(strict_types=1);

use KramKit\CheckoutFields\Api\OrderAnswersInterface;
use KramKit\CheckoutFields\Model\Analytics;
use KramKit\CheckoutFields\Model\Files\Vault;
use KramKit\CheckoutFields\Model\Projection;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\App\Area;
use Magento\Framework\App\AreaList;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory;
use Magento\Sales\Api\OrderRepositoryInterface;

if (PHP_SAPI !== 'cli' || !ctype_digit($argv[1] ?? '') || !is_file('app/bootstrap.php')) {
    throw new RuntimeException('Run from the Magento root with the order entity ID for acceptance-v2.json.');
}

require 'app/bootstrap.php';
$services = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$services->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$services->get(AreaList::class)->getArea(Area::AREA_ADMINHTML)->load(Area::PART_CONFIG);
$id = (int)$argv[1];
$order = $services->get(OrderRepositoryInterface::class)->get($id);
$records = $services->get(Records::class);
$check = static function (bool $pass, string $message): void {
    if (!$pass) {
        throw new RuntimeException($message);
    }
};
$rows = array_column($records->rows($order, 'admin'), null, 'code');
$check(isset($rows['delivery_note'], $rows['reference'], $rows['packing']), 'Complete the US order fixture.');
foreach (['customer' => ['gift', 'greeting', 'wrap'], 'email' => ['greeting'], 'documents' => ['wrap', 'packing']]
    as $channel => $expected
) {
    $check(array_column($records->rows($order, $channel), 'code') === $expected, 'Wrong projection for ' . $channel);
}
$resource = $services->get(ResourceConnection::class);
$db = $resource->getConnection('sales');
$index = $db->fetchPairs($db->select()->from($resource->getTableName(Projection::TABLE), ['field_code', 'answer'])
    ->where('order_id = ?', $id)->order('field_code'));
$check(array_keys($index) === ['delivery_note', 'packing', 'wrap'], 'Unexpected searchable fields.');
$packing = Records::display($rows['packing']);
$check($index['wrap'] === 'Ocean blue' && $index['packing'] === $packing, 'Search index is stale.');
$key = Projection::PREFIX . 'packing';
$grid = $services->get(CollectionFactory::class)->getReport('sales_order_grid_data_source');
$grid->addFieldToFilter('entity_id', $id)->addFieldToFilter($key, ['eq' => $packing]);
$check($grid->getSize() === 1 && $grid->getFirstItem()->getData($key) === $packing, 'Orders grid filter failed.');
$day = substr($order->getCreatedAt(), 0, 10);
$report = $services->get(Analytics::class)->report($day, $day, (int)$order->getStoreId());
$counts = array_column($report['fields'], 'orders', 'code');
$check(($counts['packing'] ?? 0) > 0 && $report['answered'] <= $report['total'], 'Scoped report mismatch.');
$check(!in_array('packing', array_column($report['choices'], 'code'), true), 'Free text entered the choice report.');
if (isset($rows['proof'])) {
    $file = $services->get(Vault::class)->download($id, 'proof');
    $check($file['name'] === $rows['proof']['display'] && $file['bytes'] !== '', 'Invalid attachment.');
    $api = $services->get(OrderAnswersInterface::class)->get($id);
    $proof = array_values(array_filter($api, static fn ($answer) => $answer->getCode() === 'proof'));
    $check(count($proof) === 1 && $proof[0]->getValues() === [], 'The attachment token must remain private.');
    echo "Verified attachment retrieval and service contract privacy.\n";
}
echo "Verified document, customer and email scope, search index, grid filter and analytics.\n";
