<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class Analytics
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** Count distinct orders. An unanswered question does not imply that the shopper saw it. */
    public function report(string $from, string $to, int $store): array
    {
        foreach ([$from, $to] as $input) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $input, new \DateTimeZone('UTC'));
            if (!$date || $date->format('Y-m-d') !== $input || $input < '1970-01-01') {
                throw new LocalizedException(__('Enter dates using YYYY-MM-DD.'));
            }
        }
        if ($from > $to || $store < 0) {
            throw new LocalizedException(__('Check the date range and store view.'));
        }

        $db = $this->resource->getConnection('sales');
        $orders = $db->select()->from(['o' => $this->resource->getTableName('sales_order')], [])
            ->where('o.created_at >= ?', $from . ' 00:00:00')
            ->where('o.created_at < ?', $date->modify('+1 day')->format('Y-m-d') . ' 00:00:00');
        if ($store) {
            $orders->where('o.store_id = ?', $store);
        }
        $total = (int)$db->fetchOne((clone $orders)->columns(['COUNT(*)']));
        $orders->joinInner(['f' => $this->resource->getTableName(Projection::TABLE)], 'o.entity_id=f.order_id', []);
        $answered = (int)$db->fetchOne((clone $orders)->columns(['COUNT(DISTINCT o.entity_id)']));
        $fields = $db->fetchAll((clone $orders)->columns([
            'code' => 'f.field_code', 'label' => 'MAX(f.label)', 'orders' => 'COUNT(*)',
        ])->group('f.field_code')->order(['orders DESC', 'f.field_code ASC']));
        $choices = $db->fetchAll((clone $orders)->columns([
            'code' => 'f.field_code', 'answer' => 'f.answer', 'orders' => 'COUNT(*)',
        ])->where('f.kind IN (?)', ['select', 'radio', 'checkbox'])
            ->group(['f.field_code', 'f.answer'])->order(['orders DESC', 'f.field_code ASC', 'f.answer ASC'])->limit(20));

        return compact('from', 'to', 'store', 'total', 'answered', 'fields', 'choices');
    }
}
