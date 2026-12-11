/*
 * LTP Payments for WooCommerce: botón «Copiar código» de las instrucciones de pago.
 * Lee el código del atributo `data-code` (escapado en PHP con esc_attr): nunca se interpola en JavaScript.
 */
(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var target = event.target;
        var button = target && typeof target.closest === 'function' ? target.closest('[data-ltp-payments-copy]') : null;
        if (!button) {
            return;
        }

        var code = button.dataset.code || '';
        if (code === '' || !navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
            return;
        }

        navigator.clipboard.writeText(code).then(function () {
            var copied = button.dataset.copied || '';
            if (copied !== '') {
                window.alert(copied);
            }
        });
    });
})();
