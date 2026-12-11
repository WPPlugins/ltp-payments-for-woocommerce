<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay;

use LTPPaymentsVendor\LatinPay\Authentication\KeyStore;
use LTPPaymentsVendor\LatinPay\Authentication\KeyStoreSigningKey;
use LTPPaymentsVendor\LatinPay\Authentication\NonceGenerator;
use LTPPaymentsVendor\LatinPay\Authentication\RandomNonceGenerator;
use LTPPaymentsVendor\LatinPay\Authentication\SignatureInput;
use LTPPaymentsVendor\LatinPay\Authentication\SigningKey;
use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Http\Transport;
use LTPPaymentsVendor\LatinPay\Support\Clock;
use LTPPaymentsVendor\LatinPay\Support\SystemClock;
use LTPPaymentsVendor\LatinPay\Support\UrlPolicy;
/**
 * La configuración de {@see LatinPayClient} (spec/behavior/06-api-publica.md).
 *
 * `$baseUrl` es la del entorno (pruebas o producción): el SDK NO la fija. Se ve en Portal Comercio › Mi negocio › API.
 * Debe ser `https`; `http` solo se acepta hacia `127.0.0.1`, `::1` o `localhost` (el Core simulado) o con `allowInsecureHttp`.
 */
final readonly class ClientConfig
{
    /** Cabeceras que pone el SDK (más toda `X-LP-*`): `extraHeaders` no puede usarlas (spec/behavior/06). */
    private const PROTECTED_HEADERS = ['accept', 'content-type', 'user-agent', 'idempotency-key'];
    public string $baseUrl;
    /** El firmador ya resuelto: el `SigningKey` que se dio, o un `KeyStoreSigningKey` si se dio un `KeyStore`. */
    public SigningKey $signingKey;
    /**
     * @param KeyStore|SigningKey $key Dónde vive la llave (un `KeyStore`, que devuelve el PEM) o quién firma (un
     *                                 `SigningKey`). Equivale a `key_store` / `signing_key` del spec (06).
     * @throws InvalidConfigError si algún valor es imposible.
     */
    public function __construct(
        public string $clientId,
        string $baseUrl,
        KeyStore|SigningKey $key,
        /** Tiempo máximo de la petición (el SDK hace un solo intento). Vencerlo es un resultado incierto. */
        public float $timeoutSeconds = 15.0,
        /** `null` usa CurlTransport. Un plugin de WordPress pasa su adaptador de `wp_remote_request`. */
        public ?Transport $transport = null,
        public Clock $clock = new SystemClock(),
        public NonceGenerator $nonceGenerator = new RandomNonceGenerator(),
        /**
         * Cabeceras adicionales. Solo para pruebas (por ejemplo, las `x-mock-*` del Core simulado); no son para producción.
         *
         * @var array<string, string>
         */
        public array $extraHeaders = [],
        /** Se añade al `User-Agent`. */
        public string $userAgentSuffix = '',
        /** Silencia la advertencia de la versión de PHP (ver RuntimeSupport). */
        public bool $suppressRuntimeNotices = \false,
        /**
         * Acepta `baseUrl` por `http` hacia un host que no es loopback. SOLO para desarrollo (un Core falso en otra máquina o
         * contenedor): por `http` la firma, la `Idempotency-Key` y los datos del pagador viajan sin cifrar. Nunca en producción.
         */
        public bool $allowInsecureHttp = \false
    )
    {
        if (preg_match(SignatureInput::CLIENT_ID_PATTERN, $clientId) !== 1) {
            throw new InvalidConfigError('clientId es obligatorio y no puede llevar espacios ni controles.');
        }
        $url = rtrim($baseUrl, '/');
        if (!UrlPolicy::isAllowed($url, $allowInsecureHttp)) {
            throw new InvalidConfigError('baseUrl debe ser una URL https válida, sin usuario ni contraseña (http solo hacia 127.0.0.1, ::1 o' . ' localhost, o con allowInsecureHttp en desarrollo).');
        }
        if ($timeoutSeconds <= 0.0) {
            throw new InvalidConfigError('timeoutSeconds debe ser mayor que cero.');
        }
        foreach (array_keys($extraHeaders) as $name) {
            $lower = strtolower((string) $name);
            if (in_array($lower, self::PROTECTED_HEADERS, \true) || str_starts_with($lower, 'x-lp-')) {
                throw new InvalidConfigError(sprintf('extraHeaders no puede llevar la cabecera «%s»: la pone el SDK.', (string) $name));
            }
        }
        $this->baseUrl = $url;
        $this->signingKey = $key instanceof SigningKey ? $key : new KeyStoreSigningKey($key);
    }
}
