<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Admin;

use KramKit\CheckoutFields\Model\Checkout;
use KramKit\CheckoutFields\Model\Projection;
use KramKit\CheckoutFields\Model\Records;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Magento\User\Model\User;

class OrderEdits
{
    public const HISTORY = 'kramkit_checkout_field_history';
    private const PAGE_SIZE = 20;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly OrderFactory $orderFactory,
        private readonly Checkout $checkout,
        private readonly Records $records,
        private readonly OrderAnswers $answers,
        private readonly Projection $projection
    ) {
    }

    public function form(Order $order): array
    {
        $ciphertext = $order->getData(Records::ANSWERS);
        $rows = $this->records->read($ciphertext);
        $form = $this->answers->form($order, $rows);
        if ($ciphertext && !$rows) {
            $form['fields'] = [];
            $form['unavailable'] = true;
        }

        return $form + ['revision' => $this->revision($order, $form)];
    }

    public function update(int $orderId, User $user, string $revision, string $payload, string $reason): bool
    {
        $values = $this->checkout->decode($payload);
        $reason = trim($reason);
        if (
            $reason === '' || strlen($reason) > 1020 || !mb_check_encoding($reason, 'UTF-8')
            || mb_strlen($reason, 'UTF-8') > 255 || preg_match('/[\x00-\x1F\x7F]/u', $reason)
        ) {
            throw new LocalizedException(__('Enter a reason for the change using up to 255 characters.'));
        }

        $connection = $this->resource->getConnection('sales');
        $orders = $this->resource->getTableName('sales_order');
        $connection->beginTransaction();
        try {
            $data = $connection->fetchRow(
                $connection->select()->from($orders)->where('entity_id = ?', $orderId)->forUpdate()
            );
            if (!$data) {
                throw new LocalizedException(__('This order no longer exists.'));
            }
            $order = $this->orderFactory->create()->setData($data);
            $beforeCiphertext = $order->getData(Records::ANSWERS);
            $before = $this->records->read($beforeCiphertext);
            if ($beforeCiphertext && !$before) {
                throw new LocalizedException(__('The previous checkout field answers could not be read.'));
            }
            $form = $this->answers->form($order, $before);
            if (!hash_equals($this->revision($order, $form), $revision)) {
                throw new LocalizedException(__('The checkout fields changed. Reload the order and try again.'));
            }
            $after = $this->answers->replace($order, $before, $values);
            if ($after === $before) {
                $connection->commit();
                return false;
            }
            $this->records->attach($order, $after);
            $answerColumns = [
                Records::ANSWERS => $order->getData(Records::ANSWERS),
                Records::SUMMARY => $order->getData(Records::SUMMARY),
            ];
            $where = ['entity_id = ?' => $orderId];
            $connection->update($orders, $answerColumns, $where);
            $connection->update(
                $this->resource->getTableName('sales_order_grid'),
                [Records::SUMMARY => $answerColumns[Records::SUMMARY]],
                $where
            );
            $this->projection->replace($orderId, (int)$order->getStoreId(), $after);
            $connection->insert($this->resource->getTableName(self::HISTORY), [
                'order_id' => $orderId,
                'actor_id' => (int)$user->getId(),
                'actor_name' => (string)$user->getUserName(),
                'before_answers' => $beforeCiphertext ?: $this->records->seal([]),
                'after_answers' => $answerColumns[Records::ANSWERS] ?: $this->records->seal([]),
                'reason' => $reason,
            ]);
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return true;
    }

    public function history(int $orderId, int $page): array
    {
        $connection = $this->resource->getConnection('sales');
        $history = $connection->fetchAll($connection->select()
            ->from($this->resource->getTableName(self::HISTORY))
            ->where('order_id = ?', $orderId)
            ->order('history_id DESC')
            ->limit(self::PAGE_SIZE + 1, self::PAGE_SIZE * ($page - 1)));

        return [
            'entries' => array_slice($history, 0, self::PAGE_SIZE),
            'has_more' => count($history) > self::PAGE_SIZE,
        ];
    }

    public function changes(array $entry): array
    {
        $before = array_column($this->records->read($entry['before_answers']), null, 'code');
        $after = array_column($this->records->read($entry['after_answers']), null, 'code');
        $result = [];
        foreach ($before + $after as $code => $row) {
            if (($before[$code] ?? null) === ($after[$code] ?? null)) {
                continue;
            }
            $result[] = [
                'label' => $row['label'],
                'before' => isset($before[$code]) ? Records::display($before[$code]) : null,
                'after' => isset($after[$code]) ? Records::display($after[$code]) : null,
            ];
        }
        return $result;
    }

    private function revision(Order $order, array $form): string
    {
        return hash('sha256', json_encode([
            $order->getId(), $order->getData(Records::ANSWERS), $form['fields'], $form['context'],
        ], JSON_THROW_ON_ERROR));
    }
}
