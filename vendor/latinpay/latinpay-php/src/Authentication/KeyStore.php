<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

/**
 * Dónde vive la llave privada Ed25519 del comercio. El integrador decide: una constante, una variable de entorno, una
 * base de datos cifrada… El SDK solo pide el PEM en el momento de firmar y no lo guarda.
 *
 * Las implementaciones NO deben escribir la llave en logs ni en mensajes de error.
 */
interface KeyStore
{
    /** La llave privada en PEM PKCS#8 (la que produce `openssl genpkey -algorithm ed25519`). */
    public function privateKeyPem(): string;
}
