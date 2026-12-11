<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

/** El estado de un `payment_id` en el libro de pagos (`ltp_payments_payments`), y también lo que un aviso nuevo dice de él. */
enum LedgerEntry : string
{
    case Succeeded = 'succeeded';
    case Reversed = 'reversed';
}
