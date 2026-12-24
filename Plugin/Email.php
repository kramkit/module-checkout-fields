<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Plugin;

use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\Escaper;
use Magento\Sales\Block\Items\AbstractItems;
use Magento\Sales\Model\Order;

class Email
{
    public function __construct(private readonly Records $records, private readonly Escaper $escaper)
    {
    }

    public function afterToHtml(AbstractItems $subject, string $html): string
    {
        if ($html === '') {
            return $html;
        }
        $order = $subject->getOrder();
        if (!$order instanceof Order) {
            return $html;
        }
        $rows = $this->records->rows($order, 'email');
        // Older records opted into order confirmation only.
        if (!$subject instanceof \Magento\Sales\Block\Order\Email\Items) {
            $rows = array_filter($rows, static fn (array $row): bool => array_key_exists('documents', $row));
        }
        if (!$rows) {
            return $html;
        }
        $html .= '<h3>' . $this->escaper->escapeHtml(__('Additional order details')) . '</h3><table>';
        foreach ($rows as $row) {
            $html .= '<tr><th scope="row">' . $this->escaper->escapeHtml($row['label']) . '</th><td>'
                . nl2br($this->escaper->escapeHtml(Records::display($row))) . '</td></tr>';
        }
        return $html . '</table>';
    }
}
