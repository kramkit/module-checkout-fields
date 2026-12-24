<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Resolver;

use KramKit\CheckoutFields\Model\Checkout;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\QuoteGraphQl\Model\Cart\CheckCartCheckoutAllowance;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;

class SaveFields implements ResolverInterface
{
    public function __construct(
        private readonly GetCartForUser $getCart,
        private readonly CheckCartCheckoutAllowance $allowance,
        private readonly CartRepositoryInterface $carts,
        private readonly Checkout $checkout
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $input = $args['input'];
        $quote = $this->getCart->execute(
            $input['cart_id'],
            $context->getUserId(),
            (int)$context->getExtensionAttributes()->getStore()->getId()
        );
        $this->allowance->execute($quote);
        $form = $this->checkout->form($quote);
        $types = array_column($form['fields'] ?? [], 'type', 'code');
        $values = [];
        foreach ($input['answers'] as $entry) {
            $code = $entry['code'];
            $list = $entry['values'];
            if (
                !isset($types[$code]) || isset($values[$code]) || !$list
                || ($types[$code] !== 'multiselect' && count($list) !== 1)
            ) {
                throw new GraphQlInputException(__('Check the field codes and number of answers.'));
            }
            $values[$code] = $types[$code] === 'multiselect' ? $list : $list[0];
        }
        try {
            $this->checkout->capture($quote, $values);
            $this->carts->save($quote);
        } catch (LocalizedException $error) {
            throw new GraphQlInputException(__($error->getMessage()), $error);
        }
        return ['cart' => ['model' => $quote]];
    }
}
