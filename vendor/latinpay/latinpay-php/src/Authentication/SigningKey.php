<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

/**
 * Quien sabe firmar: es lo único que el {@see RequestSigner} necesita de la llave (spec/behavior/01 y 06).
 *
 * Separa DÓNDE está la llave de QUIÉN firma. El adaptador por defecto es {@see KeyStoreSigningKey} (lee el PEM de un
 * {@see KeyStore}); en una fase posterior permitirá firmar con la llave en un HSM, KMS o Vault sin que entre en la memoria de
 * la aplicación.
 *
 * Las implementaciones NO deben escribir la llave en logs ni en mensajes de error.
 */
interface SigningKey
{
    /**
     * Firma Ed25519 del mensaje TAL CUAL (sin hash previo), como 64 bytes CRUDOS: el formato `v3=…` lo arma el
     * {@see RequestSigner}, no quien implementa esto.
     *
     * @throws \LatinPay\Errors\SigningError si no se puede firmar.
     */
    public function sign(string $message): string;
}
