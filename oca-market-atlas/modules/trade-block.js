(function () {
    'use strict';
    const settings = window.wc.wcSettings.getSetting('oca_atlas_deferred_data', null);
    if (!settings) return;
    const element = window.wp.element.createElement;
    const title = window.wp.htmlEntities.decodeEntities(settings.title);
    const description = element('p', null, 'Termin płatności wynosi ' + settings.days + ' dni od przyjęcia zamówienia.');
    window.wc.wcBlocksRegistry.registerPaymentMethod({
        name: 'oca_atlas_deferred',
        label: title,
        ariaLabel: title,
        content: description,
        edit: description,
        canMakePayment: function (context) {
            const totals = context.cartTotals;
            if (!totals || totals.currency_code !== settings.currency) return false;
            const minorAmount = Number(totals.total_price);
            const minorLimit = Math.round(settings.limit * Math.pow(10, totals.currency_minor_unit));
            return minorAmount > 0 && minorAmount <= minorLimit;
        },
        supports: { features: ['products'] }
    });
}());
