<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Files;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;

class Vault
{
    private const TABLE = 'kramkit_field_file';
    private const LIFETIME = 86400;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly EncryptorInterface $cipher,
        private readonly Sanitizer $sanitizer
    ) {
    }

    public function store(Quote $quote, string $code, string $name, string $bytes): array
    {
        $db = $this->resource->getConnection('sales');
        $table = $this->resource->getTableName(self::TABLE);
        // Reserve one first upload per question, even after another file has been replaced repeatedly.
        $used = $db->fetchPairs($db->select()->from($table, ['field_code', 'COUNT(*)'])
            ->where('quote_id = ?', (int)$quote->getId())->where('created_at >= ?', $this->cutoff())
            ->group('field_code'));
        $replacements = array_sum($used) - count($used);
        if (isset($used[$code]) ? $replacements >= 19 : count($used) >= 40) {
            throw new LocalizedException(__('The upload limit for this cart has been reached.'));
        }
        $file = $this->sanitizer->clean($name, $bytes);
        $token = bin2hex(random_bytes(32));
        $db->insert($table, [
            'token_hash' => hash('sha256', $token),
            'quote_id' => (int)$quote->getId(),
            'customer_id' => (int)$quote->getCustomerId(),
            'store_id' => (int)$quote->getStoreId(),
            'field_code' => $code,
            'filename' => $this->cipher->encrypt($file['name']),
            'payload' => $this->cipher->encrypt(base64_encode($file['bytes'])),
        ]);
        return ['name' => $file['name'], 'token' => $token];
    }

    /** Only an unclaimed file belonging to the same cart, account, field and store can enter a draft. */
    public function resolve(Quote $quote, array $rows, bool $strict = true): array
    {
        $hashes = [];
        foreach ($rows as $i => $row) {
            if ($row['type'] === 'file') {
                $hashes[$i] = hash('sha256', $row['value']);
            }
        }
        if (!$hashes) {
            return array_values($rows);
        }
        $db = $this->resource->getConnection('sales');
        $stored = $db->fetchAll($db->select()
            ->from($this->resource->getTableName(self::TABLE), ['token_hash', 'field_code', 'filename'])
            ->where('token_hash IN (?)', array_values(array_unique($hashes)))
            ->where('quote_id = ?', (int)$quote->getId())
            ->where('customer_id = ?', (int)$quote->getCustomerId())
            ->where('store_id = ?', (int)$quote->getStoreId())
            ->where('order_id IS NULL')->where('created_at >= ?', $this->cutoff()));
        $files = array_column($stored, null, 'token_hash');
        foreach ($hashes as $i => $hash) {
            $row = $rows[$i];
            $file = $files[$hash] ?? null;
            $filename = ($file['field_code'] ?? null) === $row['code'] ? $file['filename'] : null;
            $name = $filename ? $this->cipher->decrypt($filename) : '';
            if ($name === '') {
                if ($strict) {
                    throw new LocalizedException(__('Upload the file for %1 again.', $row['label']));
                }
                unset($rows[$i]);
                continue;
            }
            $rows[$i]['display'] = $name;
        }
        return array_values($rows);
    }

    /** Claim inside the sales transaction, so a rolled-back order does not consume its files. */
    public function claim(Order $order, array $row): void
    {
        $db = $this->resource->getConnection('sales');
        $id = (int)$order->getId();
        $table = $this->resource->getTableName(self::TABLE);
        $where = [
            'token_hash = ?' => hash('sha256', $row['value']),
            'field_code = ?' => $row['code'],
            'quote_id = ?' => (int)$order->getQuoteId(),
            'store_id = ?' => (int)$order->getStoreId(),
        ];
        if (!$db->update($table, ['order_id' => $id], $where + [
            'order_id IS NULL', 'created_at >= ?' => $this->cutoff(),
        ]) && !$db->fetchOne($db->select()->from($table, ['order_id'])
            ->where('token_hash = ?', $where['token_hash = ?'])->where('order_id = ?', $id))
        ) {
            throw new LocalizedException(__('An attachment expired. Upload it again before placing the order.'));
        }
    }

    public function download(int $orderId, string $code): array
    {
        $db = $this->resource->getConnection('sales');
        $row = $db->fetchRow($db->select()
            ->from($this->resource->getTableName(self::TABLE), ['filename', 'payload'])
            ->where('order_id = ?', $orderId)->where('field_code = ?', $code));
        if ($row) {
            $bytes = base64_decode($this->cipher->decrypt($row['payload']), true);
            $name = $this->cipher->decrypt($row['filename']);
            if (is_string($bytes) && $bytes !== '' && $name !== '') {
                return ['name' => $name, 'bytes' => $bytes];
            }
        }
        throw new LocalizedException(__('This attachment is unavailable.'));
    }

    public function purge(): void
    {
        $this->resource->getConnection('sales')->delete($this->resource->getTableName(self::TABLE), [
            'order_id IS NULL', 'created_at < ?' => $this->cutoff(),
        ]);
    }

    private function cutoff(): string
    {
        return gmdate('Y-m-d H:i:s', time() - self::LIFETIME);
    }
}
