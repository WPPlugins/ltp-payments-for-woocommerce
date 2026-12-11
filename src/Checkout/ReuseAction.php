<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

/** Qué hace el checkout con el cobro abierto del cliente. */
enum ReuseAction : string
{
    /** Mostrar el mismo código (llevar al cliente a la página de gracias del pedido existente). No se crea nada. */
    case Reuse = 'reuse';
    /** Crear pedido y cobro nuevos (flujo de §7.1). */
    case CreateNew = 'create_new';
}
