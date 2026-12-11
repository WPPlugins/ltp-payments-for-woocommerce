<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Qué le pasó al cobro, según el aviso de LatinPay. */
enum PaymentFactType : string
{
    case Succeeded = 'succeeded';
    case Reversed = 'reversed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    /** `receivable.deletion_scheduled`: borrado diferido programado; el cobro deja de reutilizarse pero sigue vivo. */
    case DeletionScheduled = 'deletion_scheduled';
    /** `receivable.deleted`: Core borró la deuda; se trata como una anulación. */
    case Deleted = 'deleted';
}
