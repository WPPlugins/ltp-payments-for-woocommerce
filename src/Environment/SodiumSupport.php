<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/** Cómo se dispone de sodium en el servidor. */
enum SodiumSupport : string
{
    /** La extensión `sodium` de PHP. */
    case Native = 'native';
    /** Solo el polyfill `sodium_compat` que trae WordPress: funciona, pero firmar y verificar es más lento. */
    case Emulated = 'emulated';
    /** Ni extensión ni polyfill. Lo detecta la guardia de arranque (el plugin ni siquiera carga). */
    case Missing = 'missing';
}
