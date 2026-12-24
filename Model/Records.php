<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

class Records
{
    public const DRAFT = 'kramkit_field_draft';
    public const ANSWERS = 'kramkit_field_answers';
    public const SUMMARY = 'kramkit_field_summary';

    public function __construct(
        private readonly EncryptorInterface $encryptor,
        private readonly LoggerInterface $logger
    ) {
    }

    public function seal(array $data): string
    {
        return $this->encryptor->encrypt(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function read(?string $data): array
    {
        if (!$data) {
            return [];
        }
        try {
            $decoded = json_decode($this->encryptor->decrypt($data), true, 12, JSON_THROW_ON_ERROR);
            if (is_array($decoded)) {
                return $decoded;
            }
        } catch (\Exception) {
            // Unavailable historical keys must not break the order view or its email.
        }
        $this->logger->warning('A checkout field record could not be read. Check the store encryption keys.');
        return [];
    }

    public function attach(Order $order, array $rows): void
    {
        $order->setData(self::SUMMARY, null);
        $order->setData(self::ANSWERS, null);
        if (!$rows) {
            return;
        }
        $order->setData(self::ANSWERS, $this->seal($rows));
        $parts = [];
        foreach ($rows as $row) {
            if (!empty($row['grid']) && ($row['type'] ?? '') !== 'file') {
                $parts[] = $row['label'] . ' — ' . self::display($row);
            }
        }
        if ($parts) {
            $summary = preg_replace('/\s+/u', ' ', trim(implode(' | ', $parts)));
            // The Sales grid can also be exported to spreadsheets.
            if (preg_match('/^\s*[=+@-]/u', $summary)) {
                $summary = "'" . $summary;
            }
            $order->setData(self::SUMMARY, mb_substr($summary, 0, 4000));
        }
    }

    public function rows(Order $order, string $channel): array
    {
        $rows = $this->read($order->getData(self::ANSWERS));
        return array_values(array_filter($rows, static fn (array $row): bool =>
            $channel === 'admin' || (
                ($row['type'] ?? '') !== 'file'
                && in_array($channel, ['customer', 'email', 'documents'], true)
                && !empty($row[$channel])
            )));
    }

    public static function display(array $row): string
    {
        return implode(', ', (array)$row['display']);
    }
}
