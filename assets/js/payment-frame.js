/*
 * LTP Payments for WooCommerce: la página de pago de LatinPay incrustada en la confirmación del pedido.
 *
 * El iframe empieza oculto y debajo se ve el bloque propio del plugin. Cuando la página de LatinPay avisa su altura
 * (postMessage `{source: "latinpay:payment-page", type: "resize", height}`), se muestra el iframe con esa altura y se
 * oculta el bloque. Solo se aceptan mensajes del origen del iframe y de su propia ventana. A la página se le manda el
 * alto visible de esta ventana (`{source: "latinpay:host", type: "viewport", height}`), que ella contesta siempre con su
 * altura (se repite hasta que conteste: el iframe puede cargar antes que este script) y, si abre una hoja, se desplaza
 * la tienda para que quede a la vista.
 */
(function () {
    'use strict';

    var boxes = document.querySelectorAll('[data-ltp-payments-frame]');
    Array.prototype.forEach.call(boxes, function (box) {
        var frame = box.querySelector('iframe');
        var fallback = box.querySelector('.ltp-payments-payment-fallback');
        if (!frame) {
            return;
        }

        var origin;
        try {
            origin = new URL(frame.src).origin;
        } catch (error) {
            return;
        }

        var ready = false;

        function sendViewport() {
            if (frame.contentWindow) {
                frame.contentWindow.postMessage({ source: 'latinpay:host', type: 'viewport', height: window.innerHeight }, origin);
            }
        }

        function show(height) {
            // box-sizing: border-box: el alto incluye el borde de 1px de la tarjeta.
            frame.style.height = (height + 2) + 'px';
            if (ready) {
                return;
            }
            ready = true;
            frame.style.position = 'static';
            frame.style.visibility = 'visible';
            frame.removeAttribute('aria-hidden');
            frame.removeAttribute('tabindex');
            if (fallback) {
                fallback.hidden = true;
            }
            sendViewport();
        }

        window.addEventListener('message', function (event) {
            if (event.origin !== origin || event.source !== frame.contentWindow) {
                return;
            }
            var data = event.data;
            if (!data || data.source !== 'latinpay:payment-page') {
                return;
            }

            if (data.type === 'resize' && typeof data.height === 'number' && data.height > 0 && data.height < 20000) {
                show(Math.ceil(data.height));
            } else if (data.type === 'sheet' && data.open === true && ready) {
                // La hoja de la página sale al pie del iframe: se lleva ese pie al pie de la ventana.
                var rect = frame.getBoundingClientRect();
                if (rect.bottom > window.innerHeight) {
                    window.scrollTo({ top: window.pageYOffset + rect.bottom - window.innerHeight, behavior: 'smooth' });
                }
            }
        });

        window.addEventListener('resize', sendViewport);
        frame.addEventListener('load', sendViewport);

        // El iframe puede terminar de cargar antes que este script (va en el pie) y su primer aviso de altura se pierde.
        // Se le pregunta ya y cada medio segundo hasta que conteste; la página responde cada pregunta con su altura.
        // Si en 15 s no contesta, queda el bloque propio.
        sendViewport();
        var tries = 0;
        var ask = window.setInterval(function () {
            tries += 1;
            if (ready || tries > 30) {
                window.clearInterval(ask);
                return;
            }
            sendViewport();
        }, 500);
    });
})();
