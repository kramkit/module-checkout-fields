<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Plugin;

use KramKit\CheckoutFields\Model\Projection;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns;

class GridColumns
{
    public function __construct(private readonly Projection $index, private readonly UiComponentFactory $factory)
    {
    }

    public function beforePrepare(Columns $subject): void
    {
        if ($subject->getName() !== 'sales_order_columns'
            || $subject->getContext()->getNamespace() !== 'sales_order_grid'
        ) {
            return;
        }
        $position = 210;
        foreach ($this->index->columns() as $code => $label) {
            $name = Projection::PREFIX . $code;
            $column = $this->factory->create($name, 'column', [
                'context' => $subject->getContext(),
                'data' => ['config' => [
                    'dataType' => 'text', 'filter' => 'text', 'visible' => false, 'sortable' => true,
                    'label' => (string)__('Checkout · %1 (%2)', $label, $code), 'sortOrder' => ++$position,
                ]],
            ]);
            $column->prepare();
            $subject->addComponent($name, $column);
        }
    }
}
