<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Errors\KeyGenerationError;
/**
 * Par Ed25519 generado localmente: privada PEM PKCS#8 v1 y pública PEM SPKI (spec/behavior/01, «La llave»).
 *
 * También es un KeyStore: se puede entregar directamente a ClientConfig. Generarlo no registra la llave en LatinPay.
 * La privada se exporta explícitamente con privateKeyPem(); quien integra decide cómo guardarla de forma segura.
 * StaticKeyStore evita los volcados accidentales de la privada. Se limpian los temporales propios, pero PHP puede
 * conservar copias internas: no se garantiza ocultar ni borrar por completo un secreto en memoria.
 */
final readonly class Ed25519KeyPair implements KeyStore
{
    /** RFC 8410: SEQUENCE { INTEGER 0, AlgorithmIdentifier { 1.3.101.112 }, OCTET STRING { OCTET STRING (32) } }. */
    private const PKCS8_PREFIX = "0.\x02\x01\x000\x05\x06\x03+ep\x04\"\x04 ";
    /** RFC 8410: SEQUENCE { AlgorithmIdentifier { 1.3.101.112 }, BIT STRING (33) }. */
    private const SPKI_PREFIX = "0*0\x05\x06\x03+ep\x03!\x00";
    private StaticKeyStore $privateKey;
    private function __construct(
        #[\SensitiveParameter]
        string $privateKeyPem,
        public string $publicKeyPem
    )
    {
        $this->privateKey = new StaticKeyStore($privateKeyPem);
    }
    /**
     * Un par nuevo con aleatoriedad criptográfica del sistema. No escribe archivos ni realiza peticiones HTTP.
     *
     * @throws KeyGenerationError si falla la generación local.
     */
    public static function generate(): self
    {
        if (!extension_loaded('sodium')) {
            throw new KeyGenerationError();
        }
        $seed = '';
        $pair = '';
        $privateDer = '';
        $privatePem = '';
        try {
            $seed = random_bytes(\SODIUM_CRYPTO_SIGN_SEEDBYTES);
            $pair = sodium_crypto_sign_seed_keypair($seed);
            $public = sodium_crypto_sign_publickey($pair);
            $privateDer = self::PKCS8_PREFIX . $seed;
            $privatePem = self::pem('PRIVATE KEY', $privateDer);
            return new self($privatePem, self::pem('PUBLIC KEY', self::SPKI_PREFIX . $public));
        } catch (\Throwable $error) {
            throw new KeyGenerationError($error);
        } finally {
            sodium_memzero($seed);
            sodium_memzero($pair);
            sodium_memzero($privateDer);
            sodium_memzero($privatePem);
        }
    }
    /** Exportación explícita: guarda el resultado en un gestor de secretos o cifrado, nunca en registros. */
    public function privateKeyPem(): string
    {
        return $this->privateKey->privateKeyPem();
    }
    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['publicKeyPem' => $this->publicKeyPem, 'privateKey' => '***'];
    }
    /**
     * @return never
     * @throws InvalidConfigError
     */
    public function __serialize(): array
    {
        throw new InvalidConfigError('El par Ed25519 no se puede serializar: exporta y protege la privada explícitamente.');
    }
    private static function pem(
        string $label,
        #[\SensitiveParameter]
        string $der
    ): string
    {
        return "-----BEGIN {$label}-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END {$label}-----\n";
    }
}
