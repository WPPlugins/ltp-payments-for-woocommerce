<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Qué aviso de administrador corresponde a un estado de la conexión (o ninguno). Lógica pura; el texto lo pone
 * {@see ConnectionMessages}. Un estado «sin conectar» no genera aviso: la página de ajustes ya invita a conectar.
 */
final readonly class ConnectionNotice
{
    public const ERROR = 'error';
    public const WARNING = 'warning';
    public function __construct(public string $severity, public string $key, public ?int $days = null)
    {
    }
    public static function forStatus(\LTPPayments\WooCommerce\Connection\ConnectionStatus $status): ?self
    {
        return match ($status->state) {
            \LTPPayments\WooCommerce\Connection\ConnectionState::NotConnected => null,
            \LTPPayments\WooCommerce\Connection\ConnectionState::NeedsReconnect => new self(self::ERROR, 'needs_reconnect'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::Revoked => new self(self::ERROR, 'revoked'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::SafeMode => new self(self::ERROR, 'safe_mode'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::AwaitingWebhook => new self(self::WARNING, 'awaiting_webhook'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::Connected => match ($status->expiryWarning()) {
                \LTPPayments\WooCommerce\Connection\ExpiryWarning::Imminent => new self(self::ERROR, 'expires_soon', $status->daysToExpiry),
                \LTPPayments\WooCommerce\Connection\ExpiryWarning::Soon => new self(self::WARNING, 'expires_soon', $status->daysToExpiry),
                \LTPPayments\WooCommerce\Connection\ExpiryWarning::None => null,
            },
        };
    }
}
