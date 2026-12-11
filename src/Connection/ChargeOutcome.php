<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * El resultado de pedir un cobro, en tipos del plugin. El resto del plugin nunca ve clases del SDK: habla con estos
 * resultados (diseño §6.1). Los siete están en `Connection\Outcome`:
 *
 *  - `Created`: el cobro existe; trae el código para mostrar.
 *  - `Rejected`: Core rechazó datos concretos (por campo).
 *  - `Uncertain`: no se sabe si se creó; repetir la MISMA petición (misma clave, mismo cuerpo).
 *  - `RateLimited`: demasiadas peticiones; no se procesó.
 *  - `LimitExceeded`: se superó un cupo de la tienda (por día o por monto).
 *  - `NeedsReconnect`: la credencial ya no sirve; hay que reconectar.
 *  - `Unavailable`: cualquier otro fallo; no se creó o no se pudo saber por qué.
 */
interface ChargeOutcome
{
}
