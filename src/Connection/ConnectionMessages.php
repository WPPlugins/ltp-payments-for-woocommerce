<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Los textos (en español de origen, con `__()`) de la conexión. Devuelve texto SIN escapar: quien lo imprime lo escapa. */
final class ConnectionMessages
{
    public static function statusLabel(\LTPPayments\WooCommerce\Connection\ConnectionState $state): string
    {
        return match ($state) {
            \LTPPayments\WooCommerce\Connection\ConnectionState::NotConnected => \__('Sin conectar', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::Connected => \__('Conectada', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::AwaitingWebhook => \__('Conectada, verificando webhook', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::NeedsReconnect => \__('Hay que reconectar', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::Revoked => \__('Revocada desde el Portal', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Connection\ConnectionState::SafeMode => \__('Modo seguro (cambió la dirección del sitio)', 'ltp-payments-for-woocommerce'),
        };
    }
    /** De dónde sale el secreto que cifra la llave privada (FL15), para la pantalla de la conexión. */
    public static function secretOrigin(?\LTPPayments\WooCommerce\Connection\SecretOrigin $origin): string
    {
        return match ($origin) {
            \LTPPayments\WooCommerce\Connection\SecretOrigin::Constant => \__('Llave cifrada con la constante LATINPAY_ENCRYPTION_KEY de wp-config.php.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Connection\SecretOrigin::Environment => \__('Llave cifrada con la variable de entorno LATINPAY_ENCRYPTION_KEY.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Connection\SecretOrigin::Salts => \__('Llave cifrada con las claves y salts de WordPress. Se recomienda definir LATINPAY_ENCRYPTION_KEY en wp-config.php.', 'ltp-payments-for-woocommerce'),
            null => \__('No hay ningún secreto para cifrar la llave: define LATINPAY_ENCRYPTION_KEY en wp-config.php.', 'ltp-payments-for-woocommerce'),
        };
    }
    public static function notice(\LTPPayments\WooCommerce\Connection\ConnectionNotice $notice): string
    {
        return match ($notice->key) {
            'needs_reconnect' => \__('La conexión con LatinPay ya no sirve (la llave guardada no se puede usar o venció). El método de pago está oculto hasta que vuelvas a conectar la tienda.', 'ltp-payments-for-woocommerce'),
            'revoked' => \__('LatinPay revocó la credencial de esta tienda desde el Portal. El método de pago está oculto; los cobros ya emitidos se siguen confirmando hasta que venzan.', 'ltp-payments-for-woocommerce'),
            'awaiting_webhook' => \__('La tienda ya está conectada. Falta recibir el aviso de prueba de LatinPay en la dirección de webhooks de esta tienda; hasta entonces el método de pago no se ofrece. Si tarda más de unos minutos, revisa que ningún cortafuegos o caché bloquee /wp-json/ltp-payments/v1/webhook.', 'ltp-payments-for-woocommerce'),
            'safe_mode' => \__('Esta tienda cambió de dirección (clon o migración). Por seguridad LatinPay no cobra hasta que la vuelvas a conectar.', 'ltp-payments-for-woocommerce'),
            'expires_soon' => \sprintf(
                /* translators: %d: días que faltan para que venza la credencial. */
                \_n('La credencial de LatinPay de esta tienda vence en %d día. Vuelve a conectar la tienda para renovarla.', 'La credencial de LatinPay de esta tienda vence en %d días. Vuelve a conectar la tienda para renovarla.', (int) $notice->days, 'ltp-payments-for-woocommerce'),
                (int) $notice->days
            ),
            default => '',
        };
    }
    /** El resultado de una acción del administrador (el parámetro `ltp_payments_result` de la dirección). */
    public static function result(string $result): ?string
    {
        return match ($result) {
            'disconnected' => \__('Tienda desconectada de LatinPay en este sitio. La llave local se borró y el método de pago se deshabilitó. La tienda sigue registrada en tu Portal de LatinPay: revócala allí si ya no la usas.', 'ltp-payments-for-woocommerce'),
            'connected' => \__('Tienda conectada con LatinPay. Falta recibir el aviso de prueba de LatinPay para empezar a cobrar; suele llegar en unos segundos.', 'ltp-payments-for-woocommerce'),
            'state_mismatch' => \__('No se pudo comprobar que la respuesta del Portal corresponda a esta solicitud. No se conectó nada: vuelve a pulsar «Conectar con LatinPay».', 'ltp-payments-for-woocommerce'),
            'access_denied' => \__('Rechazaste la conexión en el Portal de LatinPay. La tienda no se conectó.', 'ltp-payments-for-woocommerce'),
            'invalid_grant' => \__('El código de autorización venció, ya se usó o no corresponde a esta tienda. Vuelve a pulsar «Conectar con LatinPay».', 'ltp-payments-for-woocommerce'),
            'invalid_proof' => \__('El Portal rechazó la prueba de la llave. Suele deberse a que la hora del servidor de la tienda está desfasada: corrígela y vuelve a conectar.', 'ltp-payments-for-woocommerce'),
            'merchant_not_eligible' => \__('Tu comercio aún no puede conectar tiendas: debe estar verificado en LatinPay.', 'ltp-payments-for-woocommerce'),
            'slow_down' => \__('El Portal pide esperar un momento. Espera unos segundos y pega el código en el campo de abajo (si no han pasado 10 minutos).', 'ltp-payments-for-woocommerce'),
            'portal_unavailable' => \__('El Portal de LatinPay no está disponible ahora. Vuelve a conectar la tienda más tarde.', 'ltp-payments-for-woocommerce'),
            'uncertain' => \__('No hubo respuesta del Portal a tiempo y no se sabe si el código se usó. Vuelve a pulsar «Conectar con LatinPay».', 'ltp-payments-for-woocommerce'),
            'no_pending' => \__('No hay una conexión en curso o pasaron sus 30 minutos. Vuelve a pulsar «Conectar con LatinPay».', 'ltp-payments-for-woocommerce'),
            'invalid_code' => \__('El código está vacío o no se copió bien. Pégalo de nuevo, tal como lo muestra el Portal.', 'ltp-payments-for-woocommerce'),
            'site_not_https' => \__('Para conectar, la tienda debe usar https y la misma dirección para el sitio, el administrador y la API de WordPress.', 'ltp-payments-for-woocommerce'),
            'no_encryption_key' => \__('No hay con qué cifrar la llave de la tienda. Define LATINPAY_ENCRYPTION_KEY en wp-config.php (o las claves de seguridad de WordPress) y vuelve a conectar.', 'ltp-payments-for-woocommerce'),
            'unexpected' => \__('La conexión no se completó por una respuesta inesperada. Vuelve a intentarlo; si se repite, contacta con LatinPay.', 'ltp-payments-for-woocommerce'),
            default => null,
        };
    }
    /** El aviso permanente del modo desarrollo ({@see PortalEndpoints}). */
    public static function developmentMode(string $portalUrl): string
    {
        return \sprintf(
            /* translators: %s: dirección del Portal de desarrollo. */
            \__('LTP Payments está en MODO DESARROLLO (constantes LATINPAY_DEV_* en wp-config.php) y se conecta con %s. Nunca uses esto en una tienda real: quita esas constantes.', 'ltp-payments-for-woocommerce'),
            $portalUrl
        );
    }
}
