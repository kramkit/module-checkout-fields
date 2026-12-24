<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Plugin;

use KramKit\CheckoutFields\Model\Projection;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory;

class GridCollection
{
    public function __construct(private readonly Projection $index, private readonly ResourceConnection $resource)
    {
    }

    public function afterGetReport(CollectionFactory $subject, $collection, $requestName)
    {
        if ($requestName !== 'sales_order_grid_data_source') {
            return $collection;
        }
        $table = $this->resource->getTableName(Projection::TABLE);
        foreach ($this->index->columns() as $code => $label) {
            $key = Projection::PREFIX . $code;
            $join = $key . '.order_id = main_table.entity_id AND '
                . $collection->getConnection()->quoteInto($key . '.field_code = ?', $code);
            $collection->getSelect()->joinLeft([$key => $table], $join, [$key => 'answer']);
            $collection->addFilterToMap($key, $key . '.answer');
        }
        return $collection;
    }
}
