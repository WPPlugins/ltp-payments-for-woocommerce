<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** En qué estado está la conexión de la tienda con LatinPay (diseño §6.1). */
enum ConnectionState : string
{
    case NotConnected = 'not_connected';
    case Connected = 'connected';
    /**
     * Recién conectada: Core manda el aviso de prueba `webhook.test` DESPUÉS del canje y la tienda espera a recibirlo y
     * verificarlo (FL16). No cobra todavía: sin webhook no llegaría la confirmación de ningún pago (FL1).
     */
    case AwaitingWebhook = 'awaiting_webhook';
    /** La credencial dejó de servir (o no se puede descifrar la llave): hay que reconectar. */
    case NeedsReconnect = 'needs_reconnect';
    /** Revocada desde el Portal (`store.credential_revoked`). */
    case Revoked = 'revoked';
    /** Cambió el `site_url` (clon o migración): no se cobra hasta reconectar. */
    case SafeMode = 'safe_mode';
}
