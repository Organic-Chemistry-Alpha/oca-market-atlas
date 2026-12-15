/* WooCommerce Cart and Checkout SlotFill. React escapes the formatted estimate. */
(function () {
    'use strict';
    const checkout = window.wc && window.wc.blocksCheckout;
    if (!checkout || !checkout.ExperimentalOrderMeta) return;

    const create = window.wp.element.createElement;
    function DeliveryEstimate(props) {
        const data = (props.extensions || {})['oca-atlas-delivery'];
        return data && data.estimate ? create('p', { className: 'oca-atlas-eta' }, data.estimate) : null;
    }
    window.wp.plugins.registerPlugin('oca-market-atlas-delivery', {
        scope: 'woocommerce-checkout',
        render: function () {
            return create(checkout.ExperimentalOrderMeta, null, create(DeliveryEstimate));
        }
    });
}());
