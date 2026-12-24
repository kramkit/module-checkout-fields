<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use Magento\Framework\App\ResourceConnection;

/** Search only the answers explicitly selected for the order grid at placement. */
class Projection
{
    public const TABLE = 'kramkit_field_index';
    public const PREFIX = 'kkfield_';

    private ?array $columns = null;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function replace(int $orderId, int $storeId, array $rows): void
    {
        $db = $this->resource->getConnection('sales');
        $table = $this->resource->getTableName(self::TABLE);
        $insert = [];
        foreach ($rows as $row) {
            if (empty($row['grid']) || $row['type'] === 'file') {
                continue;
            }
            $display = preg_replace('/\s+/u', ' ', Records::display($row));
            if (preg_match('/^\s*[=+@-]/u', $display)) {
                $display = "'" . $display;
            }
            $insert[] = [
                'order_id' => $orderId, 'store_id' => $storeId, 'field_code' => $row['code'],
                'kind' => $row['type'], 'label' => $row['label'], 'answer' => mb_substr($display, 0, 4000),
            ];
        }
        $db->delete($table, ['order_id = ?' => $orderId]);
        if ($insert) {
            $db->insertMultiple($table, $insert);
        }
        $this->columns = null;
    }

    /** Use the latest recorded label per code, including retired fields. */
    public function columns(): array
    {
        if ($this->columns === null) {
            $db = $this->resource->getConnection('sales');
            $table = $this->resource->getTableName(self::TABLE);
            $latest = $db->select()->from($table, ['field_code', 'last_order' => 'MAX(order_id)'])
                ->group('field_code')->order('last_order DESC')->order('field_code')->limit(40);
            $data = $db->fetchPairs($db->select()->from(['f' => $table], ['field_code', 'label'])
                ->joinInner(['l' => $latest], 'l.last_order=f.order_id AND l.field_code=f.field_code', [])
                ->order('f.field_code'));
            $this->columns = array_filter($data, static fn($code) =>
                preg_match('/^[a-z][a-z0-9_]{0,47}$/D', (string)$code), ARRAY_FILTER_USE_KEY);
        }
        return $this->columns;
    }
}
