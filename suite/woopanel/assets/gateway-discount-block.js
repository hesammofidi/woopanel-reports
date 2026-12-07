'use strict';

(() => {
    const config = window.wooPanelGatewayDiscount;
    const blocks = window.wc?.blocksCheckout;
    const data = window.wp?.data;
    if (!config || !blocks?.extensionCartUpdate || !data || !document.querySelector('.wp-block-woocommerce-checkout')) return;

    blocks.registerCheckoutFilters(config.code, {
        coupons: coupons => coupons.map(coupon => coupon.code === config.code ? { ...coupon, label: config.label } : coupon),
    });
    const message = document.createElement('p');
    message.className = 'woopanel-gateway-offers';
    const payment = data.select('wc/store/payment');
    let desired, synced, pending = false;
    async function sync() {
        if (pending || desired === synced) return;
        const requested = desired;
        pending = true;
        try {
            await blocks.extensionCartUpdate({ namespace: config.code, data: { method: requested } });
        } catch (error) {
            blocks.processErrorResponse?.(error);
        } finally {
            synced = requested;
            pending = false;
            if (desired !== synced) void sync();
        }
    }

    const update = () => {
        const available = payment.getAvailablePaymentMethods();
        const active = payment.getActivePaymentMethod();
        if (!active) return;
        const area = document.querySelector('.wp-block-woocommerce-checkout-payment-block');
        if (area) {
            const offers = Object.entries(available).map(([id, method]) => config.offers[method.paymentMethodId || id]).filter(Boolean);
            const text = offers.join(' | ');
            if (message.textContent !== text) message.textContent = text;
            if (text && !message.isConnected) area.before(message);
            message.hidden = !text;
        }
        desired = available[active]?.paymentMethodId || active;
        void sync();
    };
    data.subscribe(update);
    update();
})();
