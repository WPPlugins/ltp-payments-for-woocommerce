/**
 * Guarda que el usuario descartó un aviso de entorno de LatinPay.
 *
 * La «X» de un aviso `is-dismissible` solo lo oculta en la pantalla actual. Aquí, al pulsarla, se llama a la dirección con
 * nonce que el servidor puso en `data-ltp-payments-dismiss`, y el aviso queda descartado para ese usuario durante los días que
 * fija el plugin. Sin JavaScript el aviso vuelve a mostrarse en la pantalla siguiente (no se pierde nada).
 */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var button = event.target && event.target.closest ? event.target.closest( '.notice-dismiss' ) : null;
		var notice = button ? button.closest( '[data-ltp-payments-dismiss]' ) : null;

		if ( ! notice ) {
			return;
		}

		window.fetch( notice.getAttribute( 'data-ltp-payments-dismiss' ), { credentials: 'same-origin' } ).catch( function () {} );
	} );
}() );
