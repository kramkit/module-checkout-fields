<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Api;

/** @api */
interface OrderAnswersInterface
{
    /**
     * Read the field snapshot for a sales order entity ID.
     *
     * @param int $orderId
     * @return \KramKit\CheckoutFields\Api\Data\AnswerInterface[]
     */
    public function get(int $orderId): array;
}
