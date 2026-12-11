<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** El estado de un caso de «Requiere atención». */
enum AlertState : string
{
    /** Pendiente de que un humano lo mire. */
    case Open = 'open';
    /** Un administrador lo marcó como revisado (con nota de auditoría). */
    case Reviewed = 'reviewed';
    /** Se resolvió solo: el pedido se pagó, se completó o se canceló después de levantar el aviso. */
    case Resolved = 'resolved';
}
