<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Decide en qué estado está la conexión (diseño §6.1, §6.4 y §6.5). Lógica pura, sin red.
 *
 * Orden de las comprobaciones (la primera que aplica gana):
 *  1. sin registro o desconectada a mano → `NotConnected`
 *  2. revocada desde el Portal → `Revoked`
 *  3. el `site_url` cambió (clon o migración) → `SafeMode`: no se cobra hasta reconectar
 *  4. Core rechazó la credencial al cobrar, o la llave falta o no se puede descifrar → `NeedsReconnect` (nunca se apaga el método en silencio)
 *  5. la credencial ya venció → `NeedsReconnect`
 *  6. aún no llegó el `webhook.test` de la conexión → `AwaitingWebhook` («conectada, verificando webhook», FL16)
 *  7. todo bien → `Connected`, con los días que faltan para vencer (avisos a 30 y 7 días)
 */
final class StatusEvaluator
{
    public function evaluate(\LTPPayments\WooCommerce\Connection\ConnectionFacts $facts): \LTPPayments\WooCommerce\Connection\ConnectionStatus
    {
        if (!$facts->hasRecord || $facts->disconnected) {
            return new \LTPPayments\WooCommerce\Connection\ConnectionStatus(\LTPPayments\WooCommerce\Connection\ConnectionState::NotConnected);
        }
        if ($facts->revoked) {
            return new \LTPPayments\WooCommerce\Connection\ConnectionStatus(\LTPPayments\WooCommerce\Connection\ConnectionState::Revoked);
        }
        if ($facts->storedSiteUrl === null || !\LTPPayments\WooCommerce\Connection\SiteUrl::same($facts->storedSiteUrl, $facts->currentSiteUrl)) {
            return new \LTPPayments\WooCommerce\Connection\ConnectionStatus(\LTPPayments\WooCommerce\Connection\ConnectionState::SafeMode);
        }
        if ($facts->needsReconnect) {
            return new \LTPPayments\WooCommerce\Connection\ConnectionStatus(\LTPPayments\WooCommerce\Connection\ConnectionState::NeedsReconnect);
        }
        if ($facts->key !== \LTPPayments\WooCommerce\Connection\KeyState::Readable) {
            return new \LTPPayments\WooCommerce\Connection\ConnectionStatus(\LTPPayments\WooCommerce\Connection\ConnectionState::NeedsReconnect);
        }
        $days = null;
        if ($facts->expiresAt !== null) {
            $seconds = $facts->expiresAt->getTimestamp() - $facts->now->getTimestamp();
            if ($seconds <= 0) {
                return new \LTPPayments\WooCommerce\Connection\ConnectionStatus(\LTPPayments\WooCommerce\Connection\ConnectionState::NeedsReconnect, 0);
            }
            $days = intdiv($seconds, 86400);
        }
        if (!$facts->webhookVerified) {
            return new \LTPPayments\WooCommerce\Connection\ConnectionStatus(\LTPPayments\WooCommerce\Connection\ConnectionState::AwaitingWebhook, $days);
        }
        return new \LTPPayments\WooCommerce\Connection\ConnectionStatus(\LTPPayments\WooCommerce\Connection\ConnectionState::Connected, $days);
    }
}
