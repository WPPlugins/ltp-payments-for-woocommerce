<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay;

use LTPPaymentsVendor\LatinPay\Authentication\Ed25519KeyPair;
use LTPPaymentsVendor\LatinPay\Authentication\KeyStoreSigningKey;
use LTPPaymentsVendor\LatinPay\Connection\AuthorizationRequest;
use LTPPaymentsVendor\LatinPay\Connection\ConnectedStore;
use LTPPaymentsVendor\LatinPay\Connection\Pkce;
use LTPPaymentsVendor\LatinPay\Connection\PossessionProof;
use LTPPaymentsVendor\LatinPay\Connection\TokenResponseMapper;
use LTPPaymentsVendor\LatinPay\Errors\AuthorizationDeniedError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidRequestError;
use LTPPaymentsVendor\LatinPay\Errors\StateMismatchError;
use LTPPaymentsVendor\LatinPay\Errors\UnexpectedResponseError;
use LTPPaymentsVendor\LatinPay\Http\CurlTransport;
use LTPPaymentsVendor\LatinPay\Http\HttpRequest;
use LTPPaymentsVendor\LatinPay\Http\Transport;
use LTPPaymentsVendor\LatinPay\Http\TransportFailure;
use LTPPaymentsVendor\LatinPay\Support\PemKeys;
use LTPPaymentsVendor\LatinPay\Support\RuntimeSupport;
/**
 * «Conectar con LatinPay»: deja una tienda conectada con una credencial «Solo cobros» (`checkout:create`) sin copiar ni pegar
 * nada (spec/behavior/08-conexion.md). OAuth 2.0 con código de autorización y PKCE `S256`, más la prueba de posesión
 * `LP-CONNECT-ED25519-V1` de una llave que genera el SDK y que nunca sale de la tienda.
 *
 * Flujo:
 *  1. {@see start()}: guarda `state` y `codeVerifier` en la sesión del administrador (hasta 30 min) y redirige a `url`.
 *  2. En `redirectUri`: {@see codeFromCallback()} comprueba el `state` (tiempo constante) y devuelve el código.
 *  3. {@see exchange()}: genera el par Ed25519, firma la prueba y canjea el código en el Portal (UN intento). Devuelve
 *     {@see ConnectedStore}: guarda sus valores y la privada (cifrada).
 *
 * No reintenta. Salvo `SlowDownError`, un error del canje obliga a empezar de nuevo: el código ya se consumió.
 * Todos los errores son subtipos de {@see \LatinPay\Errors\LatinPayError}.
 */
final class StoreConnection
{
    private const TOKEN_PATH = '/api/v1/connect/token';
    private const AUTHORIZE_PATH = '/conectar';
    private const JSON_FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;
    private readonly Transport $transport;
    private readonly TokenResponseMapper $mapper;
    public function __construct(private readonly ConnectionConfig $config)
    {
        RuntimeSupport::warnOnce($config->suppressRuntimeNotices);
        $this->transport = $config->transport ?? new CurlTransport($config->allowInsecureHttp);
        $this->mapper = new TokenResponseMapper($config->allowInsecureHttp);
    }
    /** Un `state` y un `code_verifier` nuevos (CSPRNG) y la URL de autorización con su `code_challenge`. */
    public function start(): AuthorizationRequest
    {
        $state = Pkce::generateState();
        $verifier = Pkce::generateVerifier();
        $challenge = Pkce::challenge($verifier);
        return new AuthorizationRequest($this->authorizationUrl($state, $challenge), $state, $verifier, $challenge);
    }
    /**
     * La URL de `GET {portal_url}/conectar` (§2), con los parámetros en el orden del spec y codificados según RFC 3986.
     *
     * @throws InvalidRequestError si `state` o `code_challenge` no tienen el formato del §2.
     */
    public function authorizationUrl(string $state, string $codeChallenge): string
    {
        if (!Pkce::isValidState($state)) {
            throw new InvalidRequestError('El state debe tener de 16 a 128 caracteres de [A-Za-z0-9-._~].');
        }
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $codeChallenge) !== 1) {
            throw new InvalidRequestError('El code_challenge debe ser un SHA-256 en base64url sin relleno (43 caracteres).');
        }
        return $this->config->portalUrl . self::AUTHORIZE_PATH . '?' . http_build_query(['response_type' => 'code', 'redirect_uri' => $this->config->redirectUri, 'state' => $state, 'code_challenge' => $codeChallenge, 'code_challenge_method' => Pkce::METHOD, 'site_url' => $this->config->siteUrl, 'platform' => $this->config->platform, 'platform_version' => $this->config->platformVersion], '', '&', \PHP_QUERY_RFC3986);
    }
    /**
     * Lee la consulta de la redirección (`$_GET`) y devuelve el código, DESPUÉS de comprobar el `state` en tiempo constante.
     *
     * @param array<array-key, mixed> $query
     * @throws StateMismatchError si el `state` falta o no es `$expectedState` (no se mira nada más).
     * @throws AuthorizationDeniedError si el comerciante rechazó la conexión (`error=access_denied`).
     * @throws UnexpectedResponseError si el Portal devolvió otro `error`.
     * @throws InvalidRequestError si falta el código.
     */
    public function codeFromCallback(array $query, string $expectedState): string
    {
        $state = $query['state'] ?? null;
        if (!is_string($state) || !Pkce::stateMatches($expectedState, $state)) {
            throw new StateMismatchError();
        }
        $error = $query['error'] ?? null;
        if ($error !== null) {
            $description = is_string($query['error_description'] ?? null) ? $query['error_description'] : null;
            if ($error === AuthorizationDeniedError::ERROR) {
                throw new AuthorizationDeniedError($description);
            }
            throw new UnexpectedResponseError('El Portal devolvió un error desconocido en la redirección de la conexión.');
        }
        $code = $query['code'] ?? null;
        if (!is_string($code) || !self::isPrintable($code)) {
            throw new InvalidRequestError('La redirección no trae un código de autorización.');
        }
        return $code;
    }
    /**
     * Canjea el código (§4): genera el par Ed25519, firma la prueba de posesión con la hora del `clock` y hace UN `POST` al
     * Portal (sin redirecciones). El código pegado a mano (contingencia del §2) se canjea igual.
     *
     * @throws InvalidRequestError si el código está vacío o el `code_verifier` no tiene el formato de RFC 7636.
     * @throws \LatinPay\Errors\ConnectionError por cada `error` del Portal (§4).
     * @throws \LatinPay\Errors\UncertainResultError si no se sabe si el código se consumió (tiempo agotado, corte, 5xx).
     * @throws \LatinPay\Errors\LatinPayError
     */
    public function exchange(
        #[\SensitiveParameter]
        string $code,
        #[\SensitiveParameter]
        string $codeVerifier
    ): ConnectedStore
    {
        $code = trim($code);
        if (!self::isPrintable($code)) {
            throw new InvalidRequestError('El código de autorización está vacío o lleva espacios o caracteres de control.');
        }
        if (!Pkce::isValidVerifier($codeVerifier)) {
            throw new InvalidRequestError('El code_verifier debe tener de 43 a 128 caracteres de [A-Za-z0-9-._~].');
        }
        $keyPair = Ed25519KeyPair::generate();
        $publicKey = PemKeys::publicKeyFromSpki($keyPair->publicKeyPem);
        $proof = PossessionProof::create(new KeyStoreSigningKey($keyPair), $publicKey, $code, $this->config->siteUrl, $this->config->clock->now());
        $body = json_encode(['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $codeVerifier, 'redirect_uri' => $this->config->redirectUri, 'site_url' => $this->config->siteUrl, 'public_key' => $proof->publicKey, 'timestamp' => $proof->timestamp, 'proof' => $proof->proof, 'webhook_url' => $this->config->webhookUrl], self::JSON_FLAGS);
        $request = new HttpRequest('POST', $this->config->portalApiUrl . self::TOKEN_PATH, ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'User-Agent' => Version::userAgent($this->config->userAgentSuffix)], $body, $this->config->timeoutSeconds);
        try {
            $response = $this->transport->send($request);
        } catch (TransportFailure $failure) {
            $this->mapper->transportFailure($failure);
        }
        return $this->mapper->connectedStore($response, $keyPair, $publicKey);
    }
    private static function isPrintable(string $value): bool
    {
        return preg_match('/^[\x21-\x7E]+$/D', $value) === 1;
    }
}
