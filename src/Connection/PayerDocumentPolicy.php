<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Receivables\Currency;
use LTPPaymentsVendor\LatinPay\Receivables\DocumentType;
use LTPPaymentsVendor\LatinPay\Receivables\PayerDocumentCheck as SdkCheck;
use LTPPaymentsVendor\LatinPay\Receivables\PayerDocumentMode as SdkMode;
use LTPPaymentsVendor\LatinPay\Receivables\PayerDocumentPolicy as SdkPolicy;
use LTPPayments\WooCommerce\Money\Money;
/**
 * Adaptador de {@see SdkPolicy} hacia el resto del plugin (`Orders` y `Checkout` no importan clases del SDK).
 *
 * Toda la lógica de política (modo por defecto, umbrales por moneda y reglas de presencia/par) vive en el SDK.
 */
final readonly class PayerDocumentPolicy
{
    private function __construct(private SdkPolicy $sdk)
    {
    }
    public static function default(): self
    {
        return new self(SdkPolicy::default());
    }
    public static function required(): self
    {
        return new self(SdkPolicy::required());
    }
    public static function optional(): self
    {
        return new self(SdkPolicy::optional());
    }
    /**
     * @param array<string, string> $limits Moneda ISO 4217 => importe decimal máximo exento (ej. `['PEN' => '700.00']`).
     */
    public static function requiredAbove(array $limits): self
    {
        return new self(SdkPolicy::requiredAbove($limits));
    }
    public function mode(): \LTPPayments\WooCommerce\Connection\PayerDocumentMode
    {
        return match ($this->sdk->mode()) {
            SdkMode::Required => \LTPPayments\WooCommerce\Connection\PayerDocumentMode::Required,
            SdkMode::Optional => \LTPPayments\WooCommerce\Connection\PayerDocumentMode::Optional,
            SdkMode::RequiredAbove => \LTPPayments\WooCommerce\Connection\PayerDocumentMode::RequiredAbove,
        };
    }
    /** @return array<string, string> */
    public function limits(): array
    {
        return $this->sdk->limits();
    }
    public function requires(Money $amount): bool
    {
        $currency = Currency::tryFrom($amount->currency());
        if ($currency === null) {
            return \true;
            // Falla cerrado si el SDK no conoce la moneda.
        }
        return $this->sdk->requires($currency, $amount->toText());
    }
    public function check(?int $type, ?string $number, Money $amount): \LTPPayments\WooCommerce\Connection\PayerDocumentCheck
    {
        $currency = Currency::tryFrom($amount->currency());
        if ($currency === null) {
            // Falla cerrado: con moneda desconocida se exige el par completo.
            $hasValidType = $type !== null && DocumentType::tryFrom($type) !== null;
            $hasNumber = $number !== null && trim($number) !== '';
            if ($hasValidType && $hasNumber) {
                return \LTPPayments\WooCommerce\Connection\PayerDocumentCheck::Ok;
            }
            return $type !== null || $hasNumber ? \LTPPayments\WooCommerce\Connection\PayerDocumentCheck::Incomplete : \LTPPayments\WooCommerce\Connection\PayerDocumentCheck::Missing;
        }
        $docType = $type !== null ? DocumentType::tryFrom($type) : null;
        if ($type !== null && $docType === null) {
            return \LTPPayments\WooCommerce\Connection\PayerDocumentCheck::Incomplete;
        }
        return match ($this->sdk->check($docType, $number, $currency, $amount->toText())) {
            SdkCheck::Ok => \LTPPayments\WooCommerce\Connection\PayerDocumentCheck::Ok,
            SdkCheck::Missing => \LTPPayments\WooCommerce\Connection\PayerDocumentCheck::Missing,
            SdkCheck::Incomplete => \LTPPayments\WooCommerce\Connection\PayerDocumentCheck::Incomplete,
        };
    }
}
