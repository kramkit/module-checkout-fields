<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Plugin;

use KramKit\CheckoutFields\Block\Adminhtml\Order\CreateFields;
use Magento\Sales\Block\Adminhtml\Order\Create\Data;

class AdminCreateBlock
{
    public function afterToHtml(Data $subject, string $html): string
    {
        return $html . $subject->getLayout()->createBlock(CreateFields::class)->toHtml();
    }
}
