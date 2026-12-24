<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Setup\Patch\Data;

use KramKit\CheckoutFields\Model\Projection;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\NonTransactionableInterface;

class IndexExistingAnswers implements DataPatchInterface, NonTransactionableInterface
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Projection $projection,
        private readonly Records $records
    ) {
    }

    public function apply()
    {
        $db = $this->resource->getConnection('sales');
        $lastId = 0;
        do {
            $orders = $db->fetchAll($db->select()
                ->from($this->resource->getTableName('sales_order'), ['entity_id', 'store_id', Records::ANSWERS])
                ->where('entity_id > ?', $lastId)->where(Records::SUMMARY . ' IS NOT NULL')
                ->order('entity_id')->limit(100));
            foreach ($orders as $order) {
                $lastId = (int)$order['entity_id'];
                $rows = $this->records->read($order[Records::ANSWERS]);
                if ($rows) {
                    $this->projection->replace($lastId, (int)$order['store_id'], $rows);
                }
            }
        } while ($orders);
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
