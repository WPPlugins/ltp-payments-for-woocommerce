<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Errors\SigningError;
use LTPPaymentsVendor\LatinPay\Support\PemKeys;
/**
 * El firmador por defecto: pide el PEM al {@see KeyStore} EN CADA FIRMA (el `KeyStore` es perezoso por diseño), lo lee con
 * {@see PemKeys}, firma con libsodium y borra la clave secreta de 64 bytes de la memoria.
 *
 * Límite honesto: borrar el PEM que devolvió el `KeyStore` solo suelta NUESTRA referencia; la llave sigue viva dentro del
 * `KeyStore`, que es quien decide cuánto tiempo la guarda. El borrado real es el de la clave cruda. PHP puede conservar copias
 * internas de cadenas intermedias: no se promete borrado total.
 */
final class KeyStoreSigningKey implements SigningKey
{
    public function __construct(private readonly KeyStore $keyStore)
    {
    }
    /**
     * @throws \LatinPay\Errors\InvalidKeyError si el PEM no es una llave Ed25519 válida.
     * @throws SigningError si el `KeyStore` no pudo entregar la llave.
     */
    public function sign(string $message): string
    {
        try {
            $pem = $this->keyStore->privateKeyPem();
        } catch (LatinPayError $error) {
            throw $error;
        } catch (\Throwable $error) {
            throw new SigningError('No se pudo obtener la llave privada del KeyStore.', $error);
        }
        $secret = '';
        try {
            $secret = PemKeys::secretKeyFromPkcs8($pem);
            return sodium_crypto_sign_detached($message, $secret);
        } finally {
            sodium_memzero($pem);
            sodium_memzero($secret);
        }
    }
}
