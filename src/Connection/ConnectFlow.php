<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\ConnectionConfig;
use LTPPaymentsVendor\LatinPay\Connection\ConnectedStore;
use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Errors\SlowDownError;
use LTPPaymentsVendor\LatinPay\Http\Transport;
use LTPPaymentsVendor\LatinPay\StoreConnection;
/**
 * «Conectar con LatinPay» (DECISIONES 3.3, spec/behavior/08) sobre `StoreConnection` del SDK. El plugin NO reimplementa PKCE,
 * la prueba de posesión ni el canje: solo guarda el estado pendiente, llama al SDK y guarda lo que devuelve.
 *
 *  1. {@see self::begin()}: `start()` del SDK, guarda `state` y `code_verifier` del administrador (30 min) y devuelve la URL de
 *     autorización del Portal.
 *  2. {@see self::complete()} (retorno del navegador) o {@see self::completeWithCode()} (contingencia: el código pegado a
 *     mano): `codeFromCallback()` comprueba el `state` y `exchange()` canjea UNA vez.
 *  3. Guarda `client_id`, `merchant_id`, `webhook_id`, `api_base_url` y la dirección de la tienda, y la llave privada CIFRADA
 *     (FL15). La conexión queda «verificando webhook» hasta que llegue `webhook.test` (FL16).
 *
 * Un canje se intenta una sola vez: el estado pendiente se consume antes de canjear, salvo con `slow_down`, el único error en
 * el que el SDK permite repetir el mismo canje.
 */
final class ConnectFlow
{
    public const PLATFORM = 'woocommerce';
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\PortalEndpoints $portal, private readonly \LTPPayments\WooCommerce\Connection\PendingConnections $pending, private readonly \LTPPayments\WooCommerce\Connection\ConnectionStore $store, private readonly \LTPPayments\WooCommerce\Connection\EncryptedKeyStore $keys, private readonly \LTPPayments\WooCommerce\Connection\Clock $clock, private readonly Transport $transport, private readonly string $userAgentSuffix = '')
    {
    }
    /** La URL del Portal a la que se redirige al administrador, o por qué no se puede empezar. */
    public function begin(int $userId, \LTPPayments\WooCommerce\Connection\StoreAddresses $addresses): string|\LTPPayments\WooCommerce\Connection\ConnectResult
    {
        try {
            $authorization = $this->connection($addresses)->start();
        } catch (LatinPayError $error) {
            return \LTPPayments\WooCommerce\Connection\ConnectErrors::fromError($error);
        }
        $this->pending->put($userId, new \LTPPayments\WooCommerce\Connection\PendingConnection($authorization->state, $authorization->codeVerifier, $addresses, $this->clock->now()->getTimestamp()));
        return $authorization->url;
    }
    /** ¿Tiene este administrador un «Conectar» pendiente y vigente? (Para mostrar el campo de contingencia.) */
    public function pendingFor(int $userId): ?\LTPPayments\WooCommerce\Connection\PendingConnection
    {
        return $this->pending->get($userId);
    }
    /**
     * El retorno del Portal (`redirect_uri?code=…&state=…`, o `error=access_denied`).
     *
     * @param array<array-key, mixed> $query La consulta del retorno (`$_GET` ya sin barras).
     */
    public function complete(int $userId, array $query): \LTPPayments\WooCommerce\Connection\ConnectResult
    {
        $pending = $this->pending->take($userId);
        if ($pending === null) {
            return \LTPPayments\WooCommerce\Connection\ConnectResult::NoPending;
        }
        try {
            $connection = $this->connection($pending->addresses);
            $code = $connection->codeFromCallback($query, $pending->state);
        } catch (LatinPayError $error) {
            return \LTPPayments\WooCommerce\Connection\ConnectErrors::fromError($error);
        }
        return $this->exchange($userId, $pending, $connection, $code);
    }
    /** Contingencia (spec/behavior/08 §2): el código que el Portal mostró para copiar, pegado en el campo de auxilio. */
    public function completeWithCode(
        int $userId,
        #[\SensitiveParameter]
        string $code
    ): \LTPPayments\WooCommerce\Connection\ConnectResult
    {
        $code = trim($code);
        $pending = $this->pending->get($userId);
        if ($pending === null) {
            return \LTPPayments\WooCommerce\Connection\ConnectResult::NoPending;
        }
        if ($code === '' || preg_match('/^[\x21-\x7E]{1,512}$/D', $code) !== 1) {
            // No se envió nada: el estado sigue pendiente para volver a pegarlo.
            return \LTPPayments\WooCommerce\Connection\ConnectResult::InvalidCode;
        }
        $this->pending->forget($userId);
        try {
            $connection = $this->connection($pending->addresses);
        } catch (LatinPayError $error) {
            return \LTPPayments\WooCommerce\Connection\ConnectErrors::fromError($error);
        }
        return $this->exchange($userId, $pending, $connection, $code);
    }
    private function exchange(
        int $userId,
        \LTPPayments\WooCommerce\Connection\PendingConnection $pending,
        StoreConnection $connection,
        #[\SensitiveParameter]
        string $code
    ): \LTPPayments\WooCommerce\Connection\ConnectResult
    {
        try {
            $store = $connection->exchange($code, $pending->codeVerifier);
        } catch (SlowDownError) {
            // El único caso en el que se puede repetir el MISMO canje (si el código no venció): se conserva el estado.
            $this->pending->put($userId, $pending);
            return \LTPPayments\WooCommerce\Connection\ConnectResult::SlowDown;
        } catch (LatinPayError $error) {
            return \LTPPayments\WooCommerce\Connection\ConnectErrors::fromError($error);
        } catch (\JsonException) {
            return \LTPPayments\WooCommerce\Connection\ConnectResult::Unexpected;
        }
        return $this->save($store, $pending->addresses);
    }
    /** Primero la llave (cifrada); si no se puede cifrar, no se guarda nada y la conexión anterior, si la había, sigue igual. */
    private function save(ConnectedStore $store, \LTPPayments\WooCommerce\Connection\StoreAddresses $addresses): \LTPPayments\WooCommerce\Connection\ConnectResult
    {
        $pem = $store->keyPair->privateKeyPem();
        try {
            $this->keys->store($pem);
        } catch (\LTPPayments\WooCommerce\Connection\KeyUnavailable) {
            return \LTPPayments\WooCommerce\Connection\ConnectResult::NoEncryptionKey;
        } finally {
            sodium_memzero($pem);
        }
        // Un registro NUEVO: borra las marcas de la conexión anterior (desconectada, revocada, reconectar) y empieza sin
        // `webhook.test`. Guarda las llaves públicas de webhook que trae el canje (P1); las nuevas tras una rotación las pide
        // `CheckoutWebhookKeys` bajo demanda.
        $publicKeys = [];
        foreach ($store->webhookSigningKeys as $key) {
            $publicKeys[$key->kid] = $key->publicKeyPem;
        }
        $this->store->write(new \LTPPayments\WooCommerce\Connection\StoredConnection($store->clientId, $store->merchantId, $store->webhookId, $store->apiBaseUrl, $addresses->homeUrl, null, $publicKeys));
        return \LTPPayments\WooCommerce\Connection\ConnectResult::Connected;
    }
    /** @throws LatinPayError Si la tienda no cumple lo que exige la conexión (`InvalidConfigError`). */
    private function connection(\LTPPayments\WooCommerce\Connection\StoreAddresses $addresses): StoreConnection
    {
        $arguments = ['portalUrl' => $this->portal->portalUrl, 'portalApiUrl' => $this->portal->portalApiUrl, 'siteUrl' => $addresses->siteUrl, 'redirectUri' => $addresses->redirectUri, 'webhookUrl' => $addresses->webhookUrl, 'platform' => self::PLATFORM, 'platformVersion' => $addresses->platformVersion, 'transport' => $this->transport, 'clock' => new \LTPPayments\WooCommerce\Connection\SdkClock($this->clock), 'userAgentSuffix' => $this->userAgentSuffix, 'suppressRuntimeNotices' => \true];
        // `http` fuera de loopback SOLO en modo desarrollo (`LATINPAY_DEV_PORTAL_*`); en producción ni se nombra la opción.
        if ($this->portal->development) {
            $arguments['allowInsecureHttp'] = \true;
        }
        return new StoreConnection(new ConnectionConfig(...$arguments));
    }
}
