<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Support\Base64Url;
use LTPPaymentsVendor\LatinPay\Support\PemKeys;
use LTPPaymentsVendor\LatinPay\Webhooks\Events\WebhookEventFactory;
/**
 * Verifica que un aviso de LatinPay es auténtico y lo entrega tipado (spec/behavior/05-webhooks.md). Hito M3.
 *
 * Es independiente del cliente de la API: solo necesita las llaves PÚBLICAS de LatinPay, no la llave privada del comercio,
 * y quien recibe webhooks puede ser otro proceso que quien crea cobros. Por eso NO usa `RequestSigner` (ver `ArchitectureTest`).
 *
 * ORDEN DE COMPROBACIONES (los vectores lo fijan; la primera que falla decide, y todas fallan cerrado):
 *   1. cabeceras presentes, UNA sola vez cada una y bien formadas, con una firma `v4=`; la hora solo dígitos (`/^[0-9]{1,12}$/`) → `Malformed`
 *   2. hora dentro de ±`toleranceSeconds` (300 s exactos se aceptan) → `StaleTimestamp`
 *   3. cabeceras de identidad iguales a lo configurado → `IdentityMismatch`
 *   4. el `kid` lo conoce el KeyResolver → `UnknownKeyId` (503)
 *   5. la firma Ed25519 verifica sobre los bytes CRUDOS del cuerpo → `InvalidSignature`
 *   6. `NonceStore::reserve(endpointId configurado, nonce, 2 × toleranceSeconds)` — SOLO después de verificar la firma, para que un aviso
 *      falso no queme nonces → `ReplayedNonce`
 *   7. el cuerpo es un objeto JSON → `UnreadableEvent` (503); su `merchant_id` es el configurado (si `checkBodyIdentity`) → `IdentityMismatch`
 *   8. `EventStore::has` → `DuplicateEvent` (2xx)
 *   9. el cuerpo se tipa como el evento de `X-LatinPay-Event` (tolerante: ignora campos desconocidos; un tipo desconocido es `UnknownEvent`)
 *      → `UnreadableEvent` (503)
 *
 * Firma v4 (8 líneas): `LP-WEBHOOK-ED25519-V4`, merchant_id y endpoint_id CONFIGURADOS, evento, event-id, hora, nonce y
 * SHA-512 del cuerpo. v3 (5 líneas, en retiro) solo con `allowV3`. La firma puede venir en `X-LatinPay-Signature-V4` o,
 * cuando v3 se retire, en `X-LatinPay-Signature` con prefijo `v4=`.
 *
 * NUNCA lanza por un aviso mal hecho, pero SÍ propaga los errores del integrador: un `KeyResolver` que falla o una llave que no es un PEM
 * SPKI Ed25519 válido (`InvalidKeyError`) no son un resultado (spec/behavior/05, «Errores que no son un resultado»).
 *
 * Vectores: spec/vectors/webhook-verify.json.
 */
final class WebhookVerifier
{
    private const SIGNATURE_V4 = 'x-latinpay-signature-v4';
    private const SIGNATURE_CLASSIC = 'x-latinpay-signature';
    /** Cabeceras obligatorias, con el nombre en minúscula. */
    private const REQUIRED = ['x-latinpay-event', 'x-latinpay-event-id', 'x-latinpay-timestamp', 'x-latinpay-nonce', 'x-latinpay-key-id', 'x-latinpay-merchant-id', 'x-latinpay-endpoint-id'];
    private const LABEL_V3 = 'LP-WEBHOOK-ED25519-V3';
    private const LABEL_V4 = 'LP-WEBHOOK-ED25519-V4';
    private const V3_NOTICE = 'LatinPay: WebhookVerifier con allowV3 = true acepta firmas v3, que no atan el aviso' . ' al comercio, al endpoint ni al tipo de evento: quien quite la cabecera X-LatinPay-Signature-V4 de un aviso' . ' lo degrada a v3. Úsalo solo mientras dure el retiro de v3 y vuelve a allowV3 = false.';
    private static bool $warnedAboutV3 = \false;
    /** Con `allowV3 = true` avisa, una vez por proceso, con `E_USER_DEPRECATED` (riesgo de degradación a v3). */
    public function __construct(private readonly VerifierConfig $config)
    {
        if ($config->allowV3) {
            self::warnAboutV3Once();
        }
    }
    /**
     * Emite la advertencia de `allowV3` una sola vez por proceso.
     *
     * @internal Lo llama el constructor; `$emit` es para pruebas (por defecto, `trigger_error(..., E_USER_DEPRECATED)`).
     * @param callable(string): void|null $emit
     */
    public static function warnAboutV3Once(?callable $emit = null): void
    {
        if (self::$warnedAboutV3) {
            return;
        }
        self::$warnedAboutV3 = \true;
        if ($emit !== null) {
            $emit(self::V3_NOTICE);
            return;
        }
        trigger_error(self::V3_NOTICE, \E_USER_DEPRECATED);
    }
    /** @internal Solo para pruebas. */
    public static function resetV3Warning(): void
    {
        self::$warnedAboutV3 = \false;
    }
    /**
     * @param array<string, string|list<string>> $headers Con cualquier mayúscula en los nombres. Una lista (PSR-7) solo vale con UN elemento.
     * @param string                             $rawBody El cuerpo en bruto, tal cual llegó: en PHP, `file_get_contents('php://input')`.
     * @throws \LatinPay\Errors\InvalidKeyError Si el `KeyResolver` devuelve una llave que no es un PEM SPKI Ed25519 válido.
     */
    public function verify(array $headers, string $rawBody): VerificationResult
    {
        $h = $this->relevantHeaders($headers);
        $signature = $h === null ? null : $this->signatureOf($h);
        if ($h === null || $signature === null || !$this->areWellFormed($h)) {
            return $this->reject(VerificationOutcome::Malformed);
        }
        // 2. hora
        if (abs($this->config->clock->now() - (int) $h['x-latinpay-timestamp']) > $this->config->toleranceSeconds) {
            return $this->reject(VerificationOutcome::StaleTimestamp);
        }
        // 3. identidad de las cabeceras (solo diagnóstico: la firma se arma con lo CONFIGURADO)
        if ($h['x-latinpay-merchant-id'] !== $this->config->merchantId || $h['x-latinpay-endpoint-id'] !== $this->config->endpointId) {
            return $this->reject(VerificationOutcome::IdentityMismatch);
        }
        // 4. llave por `kid` (un fallo del resolver o un PEM inválido se PROPAGA)
        $pem = $this->config->keyResolver->publicKeyFor($h['x-latinpay-key-id']);
        if ($pem === null) {
            return $this->reject(VerificationOutcome::UnknownKeyId);
        }
        // 5. firma sobre los bytes crudos
        if (!$this->signatureVerifies($signature, $h, $rawBody, PemKeys::publicKeyFromSpki($pem))) {
            return $this->reject(VerificationOutcome::InvalidSignature);
        }
        // 6. nonce: solo tras verificar la firma, para que un aviso falso no queme nonces
        $ttl = 2 * $this->config->toleranceSeconds;
        if (!$this->config->nonceStore->reserve($this->config->endpointId, $h['x-latinpay-nonce'], $ttl)) {
            return $this->reject(VerificationOutcome::ReplayedNonce);
        }
        // 7. el cuerpo es un objeto JSON y, si se pide, es del comercio configurado
        $payload = $this->decodeObject($rawBody);
        if ($payload === null) {
            return $this->reject(VerificationOutcome::UnreadableEvent);
        }
        if ($this->config->checkBodyIdentity && ($payload['merchant_id'] ?? null) !== $this->config->merchantId) {
            return $this->reject(VerificationOutcome::IdentityMismatch);
        }
        // 8. evento ya procesado
        if ($this->config->eventStore?->has($h['x-latinpay-event-id']) === \true) {
            return $this->reject(VerificationOutcome::DuplicateEvent);
        }
        // 9. tipado (tolerante; solo falla si a un evento conocido le falta un campo obligatorio o tiene otro tipo)
        try {
            $event = WebhookEventFactory::create($h['x-latinpay-event'], $h['x-latinpay-event-id'], $payload);
        } catch (\UnexpectedValueException) {
            return $this->reject(VerificationOutcome::UnreadableEvent);
        }
        return new VerificationResult(VerificationOutcome::Ok, $event);
    }
    private function reject(VerificationOutcome $outcome): VerificationResult
    {
        return new VerificationResult($outcome);
    }
    /**
     * Las cabeceras que importan, con el nombre en minúscula. `null` si alguna viene repetida (con otra mayúscula, o como una
     * lista de más de un valor) o no es texto: no se sabe cuál valer. Las demás cabeceras se ignoran.
     *
     * @param array<string, string|list<string>> $headers
     * @return array<string, string>|null
     */
    private function relevantHeaders(array $headers): ?array
    {
        $wanted = [...self::REQUIRED, self::SIGNATURE_V4, self::SIGNATURE_CLASSIC];
        $found = [];
        foreach ($headers as $name => $value) {
            $key = strtolower((string) $name);
            if (!in_array($key, $wanted, \true)) {
                continue;
            }
            if (is_array($value)) {
                if (count($value) !== 1) {
                    return null;
                }
                $value = $value[array_key_first($value)];
            }
            if (!is_string($value) || isset($found[$key])) {
                return null;
            }
            $found[$key] = $value;
        }
        return $found;
    }
    /**
     * Qué firma se verifica y con qué versión: `X-LatinPay-Signature-V4` (`v4=`) si viene; si no, `X-LatinPay-Signature` con `v4=` (cuando
     * v3 se retire) o con `v3=` solo si `allowV3`. Con la cabecera V4 presente no se mira la clásica.
     *
     * @param array<string, string> $h
     * @return array{version: int, value: string}|null
     */
    private function signatureOf(array $h): ?array
    {
        $v4 = $h[self::SIGNATURE_V4] ?? null;
        $classic = $h[self::SIGNATURE_CLASSIC] ?? null;
        if ($v4 !== null) {
            return str_starts_with($v4, 'v4=') ? ['version' => 4, 'value' => substr($v4, 3)] : null;
        }
        if ($classic !== null && str_starts_with($classic, 'v4=')) {
            return ['version' => 4, 'value' => substr($classic, 3)];
        }
        if ($classic !== null && $this->config->allowV3 && str_starts_with($classic, 'v3=')) {
            return ['version' => 3, 'value' => substr($classic, 3)];
        }
        return null;
    }
    /**
     * Todas presentes y bien formadas: texto visible sin espacios (un salto de línea rompería el texto firmado) y la hora, solo dígitos.
     *
     * @param array<string, string> $h
     */
    private function areWellFormed(array $h): bool
    {
        foreach (self::REQUIRED as $name) {
            if (!isset($h[$name])) {
                return \false;
            }
        }
        foreach ($h as $value) {
            if (preg_match('/^[\x21-\x7E]{1,512}$/D', $value) !== 1) {
                return \false;
            }
        }
        return preg_match('/^[0-9]{1,12}$/D', $h['x-latinpay-timestamp']) === 1;
    }
    /**
     * @param array{version: int, value: string} $signature
     * @param array<string, string>              $h
     */
    private function signatureVerifies(array $signature, array $h, string $rawBody, string $publicKey): bool
    {
        try {
            $raw = Base64Url::decode($signature['value']);
        } catch (\InvalidArgumentException) {
            return \false;
        }
        if (strlen($raw) !== \SODIUM_CRYPTO_SIGN_BYTES || $publicKey === '') {
            return \false;
        }
        $text = $this->signedText($signature['version'], $h, $rawBody);
        return sodium_crypto_sign_verify_detached($raw, $text, $publicKey);
    }
    /**
     * El texto firmado. En v4 las líneas 2 y 3 son los valores CONFIGURADOS, no los de las cabeceras: quien reenvía un aviso ajeno
     * reenvía también sus cabeceras.
     *
     * @param array<string, string> $h
     */
    private function signedText(int $version, array $h, string $rawBody): string
    {
        $bodyHash = hash('sha512', $rawBody);
        if ($version === 3) {
            return implode("\n", [self::LABEL_V3, $h['x-latinpay-event-id'], $h['x-latinpay-timestamp'], $h['x-latinpay-nonce'], $bodyHash]);
        }
        return implode("\n", [self::LABEL_V4, $this->config->merchantId, $this->config->endpointId, $h['x-latinpay-event'], $h['x-latinpay-event-id'], $h['x-latinpay-timestamp'], $h['x-latinpay-nonce'], $bodyHash]);
    }
    /**
     * El cuerpo como objeto JSON (`{}` incluido), o `null` si no es JSON o es otra cosa (un arreglo, un número…).
     *
     * @return array<string, mixed>|null
     */
    private function decodeObject(string $rawBody): ?array
    {
        if (!str_starts_with(ltrim($rawBody, " \t\n\r"), '{')) {
            return null;
        }
        try {
            $decoded = json_decode($rawBody, \true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($decoded)) {
            return null;
        }
        $payload = [];
        foreach ($decoded as $key => $value) {
            $payload[(string) $key] = $value;
        }
        return $payload;
    }
}
