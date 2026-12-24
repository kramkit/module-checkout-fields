<?php

declare(strict_types=1);

namespace KramKit\CheckoutFields\Block\Adminhtml\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class Builder extends Field
{
    /** Retain Magento's value cell and inheritance control, with a separate full-width editor. */
    public function render(AbstractElement $element)
    {
        $id = $element->getHtmlId() . '_builder';
        $init = json_encode(
            ['#' . $id => ['KramKit_CheckoutFields/js/builder' => [
                'inputId' => $element->getHtmlId(),
                'titleId' => preg_replace('/_fields$/D', '_title', $element->getHtmlId()),
            ]]],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        return parent::render($element)
            . '<tr class="kcf-editor-row"><td colspan="4"><div id="' . $this->escapeHtmlAttr($id) . '"></div>'
            . '<script type="text/x-magento-init">' . $init . '</script></td></tr>';
    }
}
