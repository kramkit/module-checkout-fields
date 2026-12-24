var config = {
    config: {
        mixins: {
            'Magento_Checkout/js/view/shipping': {
                'KramKit_CheckoutFields/js/mixin/shipping': true
            },
            'Magento_Checkout/js/model/shipping-save-processor/payload-extender': {
                'KramKit_CheckoutFields/js/mixin/payload-extender': true
            }
        }
    }
};
