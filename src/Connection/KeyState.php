<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Qué se sabe de la llave privada guardada, sin exponerla. */
enum KeyState : string
{
    case Missing = 'missing';
    /** Se puede descifrar con la llave de cifrado actual. */
    case Readable = 'readable';
    /** Hay una llave guardada pero no se puede descifrar: hay que reconectar. */
    case Unreadable = 'unreadable';
}
