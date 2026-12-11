<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * Los códigos de los avisos de entorno (diseño §9.1-E). El 2 (`php_unpatched`) NO existe: la comprobación del nivel de
 * parche de PHP se descartó (D-11).
 */
enum FindingCode : string
{
    case PhpUnsupported = 'php_unsupported';
    case PhpEol = 'php_eol';
    case SodiumPolyfillOnly = 'sodium_polyfill_only';
    case WordPressUnsupported = 'wp_unsupported';
    case WooCommerceUnsupported = 'wc_unsupported';
    /** Sin `LATINPAY_ENCRYPTION_KEY` y con las salts de `wp-config.php` sin definir: el secreto de cifrado vive en la base. */
    case EncryptionSecretInDatabase = 'encryption_secret_in_database';
}
