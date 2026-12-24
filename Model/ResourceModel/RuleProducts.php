<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\ResourceModel;

use Magento\Catalog\Model\ResourceModel\Product\Collection;

class RuleProducts extends Collection
{
    /** Rule values can use any EAV attribute, including attributes excluded from the flat catalog. */
    public function isEnabledFlat(): bool
    {
        return false;
    }
}
