<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Cómo terminó un paso de «Conectar con LatinPay», en tipos del plugin (el texto lo pone {@see ConnectionMessages::result()}).
 * El valor viaja en la dirección de vuelta (`ltp_payments_result`): nunca lleva detalle del error ni datos del Portal.
 */
enum ConnectResult : string
{
    /** Canje correcto: queda «conectada, verificando webhook». */
    case Connected = 'connected';
    /** El `state` del retorno no es el que se generó: posible CSRF o un retorno viejo. No se canjeó nada. */
    case StateMismatch = 'state_mismatch';
    /** El comerciante rechazó la autorización en el Portal. */
    case Denied = 'access_denied';
    /** Código vencido, usado o de otra tienda: empezar de nuevo. */
    case InvalidGrant = 'invalid_grant';
    /** La prueba de posesión no pasó: casi siempre el reloj del servidor. */
    case InvalidProof = 'invalid_proof';
    /** El comercio aún no está `verified`. */
    case NotEligible = 'merchant_not_eligible';
    /** Demasiados canjes: se puede repetir el MISMO canje pegando el código, si no venció. */
    case SlowDown = 'slow_down';
    /** El Portal no está disponible y el código ya se consumió. */
    case PortalUnavailable = 'portal_unavailable';
    /** No se sabe si el código se consumió (tiempo agotado, corte): empezar de nuevo. */
    case Uncertain = 'uncertain';
    /** No hay un «Conectar» pendiente para este administrador, o pasaron sus 30 minutos. */
    case NoPending = 'no_pending';
    /** El código pegado está vacío o mal copiado, o el retorno no trae código. */
    case InvalidCode = 'invalid_code';
    /** La tienda no cumple lo que pide el Portal: `https` y el mismo servidor para la tienda, el retorno y el webhook. */
    case SiteNotHttps = 'site_not_https';
    /** No hay con qué cifrar la llave privada (ni constante, ni variable de entorno, ni salts). No se guardó nada. */
    case NoEncryptionKey = 'no_encryption_key';
    /** Cualquier otra cosa (respuesta inesperada, huella que no coincide, error de programación). */
    case Unexpected = 'unexpected';
}
