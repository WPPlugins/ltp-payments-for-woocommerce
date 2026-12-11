<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** De dónde sale el secreto con el que se cifra la llave privada, en orden de preferencia (FL15, WC11). */
enum SecretOrigin : string
{
    /** La constante `LATINPAY_ENCRYPTION_KEY` de `wp-config.php`. */
    case Constant = 'constant';
    /** La variable de entorno `LATINPAY_ENCRYPTION_KEY`. */
    case Environment = 'environment';
    /** Mínimo automático: las claves y *salts* de WordPress. */
    case Salts = 'salts';
}
