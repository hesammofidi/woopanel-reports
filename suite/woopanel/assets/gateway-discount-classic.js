'use strict';

jQuery(function ($) {
    const selected = () => $('form.checkout input[name="payment_method"]:checked').val();
    let previous = selected();
    $(document.body).on('payment_method_selected', () => {
        const method = selected();
        if (method === undefined || method === previous) return;
        previous = method;
        $(document.body).trigger('update_checkout');
    });
});
