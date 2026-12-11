<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Authentication\KeyStore;
/**
 * La llave privada Ed25519 de la tienda, guardada CIFRADA con `sodium_crypto_secretbox` (FL15, WC11). Implementa el
 * `KeyStore` del SDK: el SDK pide el PEM solo en el instante de firmar, aquí se descifra en ese momento.
 *
 * Formato guardado: `v1:` + base64(nonce de 24 bytes + texto cifrado). Nunca se escribe la llave en texto plano ni en un
 * mensaje de error: los fallos son {@see KeyUnavailable} con un motivo fijo.
 *
 * Si no se puede descifrar (cambiaron las *salts* o la constante), {@see self::state()} lo dice y la conexión pasa a
 * «reconectar»; no se apaga el método en silencio.
 */
final class EncryptedKeyStore implements KeyStore
{
    public const OPTION = 'ltp_payments_private_key';
    private const PREFIX = 'v1:';
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\OptionStore $options, private readonly \LTPPayments\WooCommerce\Connection\EncryptionKey $encryptionKey, private readonly string $option = self::OPTION)
    {
    }
    /**
     * Cifra y guarda la llave. La usará el flujo «Conectar» cuando exista; hoy solo la usan las pruebas.
     *
     * @throws KeyUnavailable Si no hay ningún secreto con el que cifrar.
     */
    public function store(
        #[\SensitiveParameter]
        string $privateKeyPem
    ): void
    {
        $key = $this->encryptionKey->bytes();
        if ($key === null) {
            throw new \LTPPayments\WooCommerce\Connection\KeyUnavailable(\LTPPayments\WooCommerce\Connection\KeyUnavailable::NO_ENCRYPTION_KEY);
        }
        try {
            $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = sodium_crypto_secretbox($privateKeyPem, $nonce, $key);
            $this->options->set($this->option, self::PREFIX . base64_encode($nonce . $cipher));
        } finally {
            sodium_memzero($key);
        }
    }
    public function has(): bool
    {
        $stored = $this->options->get($this->option);
        return is_string($stored) && $stored !== '';
    }
    public function state(): \LTPPayments\WooCommerce\Connection\KeyState
    {
        if (!$this->has()) {
            return \LTPPayments\WooCommerce\Connection\KeyState::Missing;
        }
        try {
            $pem = $this->privateKeyPem();
            sodium_memzero($pem);
            return \LTPPayments\WooCommerce\Connection\KeyState::Readable;
        } catch (\LTPPayments\WooCommerce\Connection\KeyUnavailable) {
            return \LTPPayments\WooCommerce\Connection\KeyState::Unreadable;
        }
    }
    /**
     * @throws KeyUnavailable
     */
    public function privateKeyPem(): string
    {
        $stored = $this->options->get($this->option);
        if (!is_string($stored) || $stored === '') {
            throw new \LTPPayments\WooCommerce\Connection\KeyUnavailable(\LTPPayments\WooCommerce\Connection\KeyUnavailable::MISSING);
        }
        if (!str_starts_with($stored, self::PREFIX)) {
            throw new \LTPPayments\WooCommerce\Connection\KeyUnavailable(\LTPPayments\WooCommerce\Connection\KeyUnavailable::MALFORMED);
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), \true);
        if ($raw === \false || strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + \SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new \LTPPayments\WooCommerce\Connection\KeyUnavailable(\LTPPayments\WooCommerce\Connection\KeyUnavailable::MALFORMED);
        }
        $key = $this->encryptionKey->bytes();
        if ($key === null) {
            throw new \LTPPayments\WooCommerce\Connection\KeyUnavailable(\LTPPayments\WooCommerce\Connection\KeyUnavailable::NO_ENCRYPTION_KEY);
        }
        try {
            $plain = sodium_crypto_secretbox_open(substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
        } finally {
            sodium_memzero($key);
        }
        if ($plain === \false) {
            throw new \LTPPayments\WooCommerce\Connection\KeyUnavailable(\LTPPayments\WooCommerce\Connection\KeyUnavailable::CANNOT_DECRYPT);
        }
        return $plain;
    }
    /** Borra la llave guardada («Desconectar», desinstalar). No toca Core. */
    public function wipe(): void
    {
        $this->options->delete($this->option);
    }
}
