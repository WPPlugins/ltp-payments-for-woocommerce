<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * Algo está mal configurado: una llave que no se puede leer, un `baseUrl` inválido, un tiempo de espera imposible.
 *
 * Se lanza ANTES de enviar nada, así que nunca es un resultado incierto, y no se reintenta: reintentar no lo arregla.
 * Los mensajes son fijos y nunca reproducen la llave ni un fragmento de lo que se leyó.
 */
abstract class ConfigurationError extends LatinPayError
{
}
