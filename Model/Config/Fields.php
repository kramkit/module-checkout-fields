<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Model\Config;

use KramKit\CheckoutFields\Model\Definitions;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Registry;

class Fields extends Value
{
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly Definitions $definitions,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    public function beforeSave()
    {
        $value = $this->getValue();
        if ($value !== null && !is_string($value)) {
            throw new LocalizedException(__('Enter a valid checkout field configuration.'));
        }
        $this->setValue($this->definitions->serialize((string)$value));
        return parent::beforeSave();
    }
}
