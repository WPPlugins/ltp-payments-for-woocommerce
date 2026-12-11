<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * La ÚNICA entrada a LatinPay desde el resto del plugin (diseño §3 y §6.1). Todo lo que cambie con las credenciales
 * «Solo cobros» («Conectar», la ruta `/api/checkout/v1`, `commission_payer`, los eventos nuevos) se resuelve detrás de
 * esta interfaz y solo en `Connection`.
 *
 * Por ahora es solo la interfaz; las implementaciones (la real, con el SDK, y la fuente solo de pruebas contra Core) son
 * de la fase siguiente. No hay consulta de cobros (D-25) ni «Verificar pago».
 */
interface LatinPayAccess
{
    /**
     * Pide UN cobro. Nunca lanza por un fallo del SDK: lo traduce a un {@see ChargeOutcome}. Con un resultado incierto
     * el llamador repite la misma petición (misma clave, mismo cuerpo guardado).
     */
    public function createCharge(\LTPPayments\WooCommerce\Connection\ChargeRequest $request): \LTPPayments\WooCommerce\Connection\ChargeOutcome;
    /** El verificador de avisos, listo para usarse con las llaves y los almacenes de esta tienda. */
    public function verifier(): \LTPPayments\WooCommerce\Connection\EventVerifier;
    /** El estado de la conexión, sin salir a la red (solo con lo guardado). */
    public function status(): \LTPPayments\WooCommerce\Connection\ConnectionStatus;
}
