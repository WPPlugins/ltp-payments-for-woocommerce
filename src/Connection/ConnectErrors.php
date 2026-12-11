<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Errors\AuthorizationDeniedError;
use LTPPaymentsVendor\LatinPay\Errors\ConfigurationError;
use LTPPaymentsVendor\LatinPay\Errors\ConnectionUnavailableError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidGrantError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidProofError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidRequestError;
use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Errors\MerchantNotEligibleError;
use LTPPaymentsVendor\LatinPay\Errors\SlowDownError;
use LTPPaymentsVendor\LatinPay\Errors\StateMismatchError;
use LTPPaymentsVendor\LatinPay\Errors\UncertainResultError;
/**
 * Traduce los errores de `StoreConnection` del SDK a {@see ConnectResult}. Es el único sitio que conoce los errores de la
 * conexión; ni su mensaje ni el `error_description` del Portal salen de aquí (solo el código).
 */
final class ConnectErrors
{
    public static function fromError(LatinPayError $error): \LTPPayments\WooCommerce\Connection\ConnectResult
    {
        return match (\true) {
            $error instanceof StateMismatchError => \LTPPayments\WooCommerce\Connection\ConnectResult::StateMismatch,
            $error instanceof AuthorizationDeniedError => \LTPPayments\WooCommerce\Connection\ConnectResult::Denied,
            $error instanceof InvalidGrantError => \LTPPayments\WooCommerce\Connection\ConnectResult::InvalidGrant,
            $error instanceof InvalidProofError => \LTPPayments\WooCommerce\Connection\ConnectResult::InvalidProof,
            $error instanceof MerchantNotEligibleError => \LTPPayments\WooCommerce\Connection\ConnectResult::NotEligible,
            $error instanceof SlowDownError => \LTPPayments\WooCommerce\Connection\ConnectResult::SlowDown,
            $error instanceof ConnectionUnavailableError => \LTPPayments\WooCommerce\Connection\ConnectResult::PortalUnavailable,
            $error instanceof UncertainResultError => \LTPPayments\WooCommerce\Connection\ConnectResult::Uncertain,
            // El código está vacío o con espacios, o el retorno no trae código: no se envió nada.
            $error instanceof InvalidRequestError => \LTPPayments\WooCommerce\Connection\ConnectResult::InvalidCode,
            // `https`, mismo servidor… (ConnectionConfig) o un Portal sin https fuera del modo desarrollo (WpTransport).
            $error instanceof ConfigurationError => \LTPPayments\WooCommerce\Connection\ConnectResult::SiteNotHttps,
            // InvalidConnectRequestError (error de programación), UnexpectedResponseError (incluida una huella que no
            // coincide con la llave generada), KeyGenerationError y cualquier otro.
            default => \LTPPayments\WooCommerce\Connection\ConnectResult::Unexpected,
        };
    }
}
