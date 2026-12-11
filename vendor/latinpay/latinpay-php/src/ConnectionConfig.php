<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay;

use LTPPaymentsVendor\LatinPay\Connection\ConnectionUrls;
use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Http\Transport;
use LTPPaymentsVendor\LatinPay\Support\Clock;
use LTPPaymentsVendor\LatinPay\Support\SystemClock;
use LTPPaymentsVendor\LatinPay\Support\UrlPolicy;
/**
 * La configuración de {@see StoreConnection} («Conectar con LatinPay», spec/behavior/08-conexion.md).
 *
 * `$portalUrl` (la pantalla `/conectar` del Portal Comercio) y `$portalApiUrl` (el backend del canje) son las del entorno: el
 * SDK no las fija; deben ser `https` (`http` solo hacia `127.0.0.1`, `::1` o `localhost`, o con `allowInsecureHttp`). La misma
 * política se aplica al `api_base_url` que devuelve el canje. `$siteUrl`, `$redirectUri` y `$webhookUrl` son de la tienda y se validan aquí (§2 y §4).
 */
final readonly class ConnectionConfig
{
    private const MAX_PLATFORM_LENGTH = 40;
    public string $portalUrl;
    public string $portalApiUrl;
    /**
     * @throws InvalidConfigError si algún valor es imposible.
     */
    public function __construct(
        string $portalUrl,
        string $portalApiUrl,
        /** El origen de la tienda: `https://host[:puerto]`, en minúsculas, sin ruta ni barra final. */
        public string $siteUrl,
        /** Adonde vuelve el navegador del comerciante: `https` y del mismo host que `$siteUrl`. */
        public string $redirectUri,
        /** Donde la tienda recibe los webhooks: `https` y del mismo host que `$siteUrl`. */
        public string $webhookUrl,
        /** `woocommerce`, `prestashop`, `opencart`, `magento`… (hasta 40 caracteres; solo se muestra y se guarda). */
        public string $platform,
        /** La versión del CMS (hasta 40 caracteres). */
        public string $platformVersion,
        /** Tiempo máximo del canje (un solo intento). Vencerlo es un resultado incierto. */
        public float $timeoutSeconds = 15.0,
        /** `null` usa CurlTransport. */
        public ?Transport $transport = null,
        public Clock $clock = new SystemClock(),
        /** Se añade al `User-Agent`. */
        public string $userAgentSuffix = '',
        /** Silencia la advertencia de la versión de PHP (ver RuntimeSupport). */
        public bool $suppressRuntimeNotices = \false,
        /**
         * Acepta `portalUrl`, `portalApiUrl` (y el `api_base_url` del canje) por `http` hacia un host que no es loopback. SOLO
         * para desarrollo (un Portal o Core falso): por `http` el código de autorización y la prueba de posesión viajan sin
         * cifrar. Nunca en producción.
         */
        public bool $allowInsecureHttp = \false
    )
    {
        $this->portalUrl = self::baseUrl($portalUrl, 'portalUrl', $allowInsecureHttp);
        $this->portalApiUrl = self::baseUrl($portalApiUrl, 'portalApiUrl', $allowInsecureHttp);
        if (!ConnectionUrls::isValidSiteUrl($siteUrl)) {
            throw new InvalidConfigError('siteUrl debe ser el origen https de la tienda, en minúsculas y sin ruta, consulta ni barra final' . ' (por ejemplo, https://tienda.pe).');
        }
        if (!ConnectionUrls::isSameHostHttps($siteUrl, $redirectUri)) {
            throw new InvalidConfigError('redirectUri debe ser https, del mismo host que siteUrl, sin fragmento y de hasta 2048 caracteres.');
        }
        if (!ConnectionUrls::isSameHostHttps($siteUrl, $webhookUrl)) {
            throw new InvalidConfigError('webhookUrl debe ser https, del mismo host que siteUrl, sin fragmento y de hasta 2048 caracteres.');
        }
        foreach (['platform' => $platform, 'platformVersion' => $platformVersion] as $name => $value) {
            if (preg_match('/^[^\x00-\x1F\x7F]{1,' . self::MAX_PLATFORM_LENGTH . '}$/Du', $value) !== 1) {
                throw new InvalidConfigError("{$name} es obligatorio, de hasta 40 caracteres y sin caracteres de control.");
            }
        }
        if ($timeoutSeconds <= 0.0) {
            throw new InvalidConfigError('timeoutSeconds debe ser mayor que cero.');
        }
    }
    /** @throws InvalidConfigError */
    private static function baseUrl(string $url, string $name, bool $allowInsecureHttp): string
    {
        $url = rtrim($url, '/');
        $parts = parse_url($url);
        if (!is_array($parts) || !UrlPolicy::isAllowed($url, $allowInsecureHttp) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidConfigError("{$name} debe ser una URL https válida, sin usuario, contraseña, consulta ni fragmento (http solo hacia" . ' 127.0.0.1, ::1 o localhost, o con allowInsecureHttp en desarrollo).');
        }
        return $url;
    }
}
