<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Estado local de un cobro en la tabla `ltp_payments_charges` (diseño §5 y §7.7). */
enum ChargeState : string
{
    /**
     * Reclamado: la fila existe (y con ella el cerrojo de creación, por el índice único del pedido) pero Core aún no
     * respondió. Con un resultado incierto se queda así y el siguiente intento repite la MISMA petición.
     */
    case Creating = 'creating';
    /** Abierto: el código puede pagarse. */
    case Active = 'active';
    /** Desvinculado (§7.7): el cliente hizo otro cobro; este sigue pagable hasta vencer, pero ya no se reutiliza. */
    case Superseded = 'superseded';
    /**
     * Core programó el borrado diferido (`receivable.deletion_scheduled`): ya no se reutiliza, pero sigue contando como vivo
     * (bloqueo FL12 y un posible pago dentro de la ventana de gracia). Se cierra con `receivable.deleted`.
     */
    case DeletionScheduled = 'deletion_scheduled';
    /** Vencido por plazo (`receivable.expired` o el reloj local). */
    case Expired = 'expired';
    /** Anulado por Core (`receivable.cancelled` o `receivable.deleted`); distinto de `Expired`, que es por plazo. */
    case Cancelled = 'cancelled';
    case Paid = 'paid';
    /** Desajustado: el total del pedido cambió después de crear el cobro (§7.1, capa 3). Hay que avisar al administrador. */
    case Mismatch = 'mismatch';
}
