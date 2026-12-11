/**
 * «Conectar con LatinPay» se abre en otra pestaña (el administrador no abandona su tienda). Cuando vuelve a esta pestaña,
 * se recarga para mostrar el estado nuevo de la conexión. Sin dependencias y sin datos: solo lee el atributo del enlace.
 */
(function () {
	var opened = false;
	document.addEventListener('click', function (event) {
		var link = event.target instanceof Element ? event.target.closest('[data-ltp-payments-connect]') : null;
		if (link) {
			opened = true;
		}
	});
	document.addEventListener('visibilitychange', function () {
		if (opened && document.visibilityState === 'visible') {
			opened = false;
			window.location.reload();
		}
	});
})();
