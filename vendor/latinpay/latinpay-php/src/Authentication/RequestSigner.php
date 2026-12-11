<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Authentication;

use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Errors\SigningError;
use LTPPaymentsVendor\LatinPay\Support\Base64Url;
/**
 * Firma las peticiones a Core con Ed25519 v3 (spec/behavior/01-firma-de-peticiones.md). Hito M1.
 *
 * Reglas que no se negocian: Ed25519 SIN hash previo del texto; SHA-512 solo del cuerpo (la cadena vacía si no hay); método en
 * mayúsculas; sin salto de línea final; firma en base64url sin relleno (`v3=` + 86 caracteres).
 *
 * Aquí vive el PROTOCOLO; la criptografía y la llave viven en el {@see SigningKey}. No guarda estado: cada intento de una
 * petición se firma de nuevo, con su nonce y su hora.
 *
 * Vectores: spec/vectors/signing.json.
 */
final class RequestSigner
{
    public function __construct(private readonly SigningKey $signingKey)
    {
    }
    /** SHA-512 en hexadecimal minúscula de los bytes del cuerpo. */
    public function bodySha512(string $body): string
    {
        return hash('sha512', $body);
    }
    /** El texto de siete líneas que se firma, sin salto de línea final. */
    public function canonicalText(SignatureInput $input): string
    {
        return implode("\n", ['LP-ED25519-V3', $input->clientId, (string) $input->timestamp, $input->nonce, strtoupper($input->method), $input->path, $this->bodySha512($input->body)]);
    }
    /**
     * La cabecera `X-LP-Signature`: `v3=` + la firma en base64url sin relleno.
     *
     * @throws SigningError si el firmador falla o no devuelve exactamente 64 bytes.
     */
    public function sign(SignatureInput $input): string
    {
        try {
            $raw = $this->signingKey->sign($this->canonicalText($input));
        } catch (LatinPayError $error) {
            throw $error;
        } catch (\Throwable $error) {
            throw new SigningError('El firmador no pudo firmar la petición.', $error);
        }
        if (strlen($raw) !== \SODIUM_CRYPTO_SIGN_BYTES) {
            throw new SigningError('El firmador no devolvió una firma Ed25519 de 64 bytes.');
        }
        return 'v3=' . Base64Url::encode($raw);
    }
    /**
     * Las cuatro cabeceras de firma: `X-LP-Key-Id`, `X-LP-Timestamp`, `X-LP-Nonce` y `X-LP-Signature`.
     *
     * @return array<string, string>
     * @throws SigningError
     */
    public function headers(SignatureInput $input): array
    {
        return ['X-LP-Key-Id' => $input->clientId, 'X-LP-Timestamp' => (string) $input->timestamp, 'X-LP-Nonce' => $input->nonce, 'X-LP-Signature' => $this->sign($input)];
    }
}
