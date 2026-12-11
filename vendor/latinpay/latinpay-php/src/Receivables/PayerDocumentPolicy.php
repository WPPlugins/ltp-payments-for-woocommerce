<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Receivables;

use LTPPaymentsVendor\LatinPay\Errors\InvalidConfigError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidRequestError;
/**
 * Política del documento del pagador al crear un cobro (`spec/behavior/03-cobros.md`).
 *
 * Decide si el documento es obligatorio (`required`), opcional (`optional`), o obligatorio por encima de un umbral por
 * moneda (`required_above`), y comprueba que `documentType` y `document` vayan juntos. No valida dígitos ni largo (eso
 * lo valida Core) y no oculta campos en los plugins.
 *
 * @internal Solo para los plugins de LatinPay; no es API pública del SDK.
 */
final readonly class PayerDocumentPolicy
{
    /**
     * @param array<string, string> $limits Moneda ISO 4217 => importe decimal máximo exento (ej. `['PEN' => '700.00']`).
     */
    private function __construct(private PayerDocumentMode $mode, private array $limits = [])
    {
    }
    /**
     * LA PERILLA (única). Para cambiar la política de todos los plugins se edita ESTA declaración y el `default` del
     * vector `spec/vectors/payer-document-policy.json`:
     *   obligatorio (hoy):  self::required()
     *   opcional:           self::optional()
     *   depende del monto:  self::requiredAbove(['PEN' => '700.00', 'USD' => '200.00'])
     */
    public static function default(): self
    {
        return self::required();
    }
    public static function required(): self
    {
        return new self(PayerDocumentMode::Required);
    }
    public static function optional(): self
    {
        return new self(PayerDocumentMode::Optional);
    }
    /**
     * Obligatorio cuando `amount + commission` supera de forma estricta el límite de la moneda.
     *
     * @param array<string, string> $limits Moneda (`'PEN'`, `'USD'`) => importe decimal positivo en texto.
     * @throws InvalidConfigError Si algún límite está vacío, mal formado o la moneda es inválida.
     */
    public static function requiredAbove(array $limits): self
    {
        if ($limits === []) {
            throw new InvalidConfigError('requiredAbove requiere al menos un límite por moneda.');
        }
        $normalized = [];
        foreach ($limits as $currency => $amount) {
            if (!is_string($currency) || $currency === '') {
                throw new InvalidConfigError('Cada clave de límite debe ser un código de moneda no vacío.');
            }
            if (!is_string($amount) || self::toCents($amount) === null) {
                throw new InvalidConfigError(sprintf('El límite de «%s» debe ser un importe decimal válido con hasta 2 decimales.', $currency));
            }
            $normalized[$currency] = $amount;
        }
        return new self(PayerDocumentMode::RequiredAbove, $normalized);
    }
    public function mode(): PayerDocumentMode
    {
        return $this->mode;
    }
    /** @return array<string, string> */
    public function limits(): array
    {
        return $this->limits;
    }
    /** Indica si esta política exige el documento del pagador para el importe y moneda dados. */
    public function requires(Currency $currency, string $amount, ?string $commission = null): bool
    {
        return match ($this->mode) {
            PayerDocumentMode::Required => \true,
            PayerDocumentMode::Optional => \false,
            PayerDocumentMode::RequiredAbove => $this->exceedsLimit($currency, $amount, $commission),
        };
    }
    /** Comprueba presencia y par del documento; no valida dígitos ni largo. */
    public function check(?DocumentType $type, ?string $number, Currency $currency, string $amount, ?string $commission = null): PayerDocumentCheck
    {
        $hasType = $type !== null;
        $hasNumber = $number !== null && trim($number) !== '';
        if ($hasType && $hasNumber) {
            return PayerDocumentCheck::Ok;
        }
        if ($hasType || $hasNumber) {
            return PayerDocumentCheck::Incomplete;
        }
        return $this->requires($currency, $amount, $commission) ? PayerDocumentCheck::Missing : PayerDocumentCheck::Ok;
    }
    /**
     * Comprueba la política y lanza {@see InvalidRequestError} antes de enviar si el documento falta o está incompleto.
     *
     * @throws InvalidRequestError
     */
    public function enforce(?DocumentType $type, ?string $number, Currency $currency, string $amount, ?string $commission = null): void
    {
        match ($this->check($type, $number, $currency, $amount, $commission)) {
            PayerDocumentCheck::Ok => null,
            PayerDocumentCheck::Missing => throw new InvalidRequestError('El documento del pagador (payer.document y payer.documentType) es obligatorio.'),
            PayerDocumentCheck::Incomplete => throw new InvalidRequestError('El tipo y el número del documento del pagador (payer.document y payer.documentType) ' . 'deben enviarse juntos.'),
        };
    }
    private function exceedsLimit(Currency $currency, string $amount, ?string $commission): bool
    {
        $limit = $this->limits[$currency->value] ?? null;
        if ($limit === null) {
            return \true;
            // Falla cerrado: moneda sin límite configurado.
        }
        $limitCents = self::toCents($limit);
        $amountCents = self::toCents($amount);
        $commissionCents = $commission === null ? 0 : self::toCents($commission);
        if ($limitCents === null || $amountCents === null || $commissionCents === null) {
            return \true;
            // Falla cerrado: importe inválido.
        }
        return $amountCents + $commissionCents > $limitCents;
    }
    /**
     * Convierte un importe decimal positivo en texto (`"700.00"`, `"10.5"`, `"8"`) a céntimos enteros, sin `float`.
     * Devuelve `null` si no cumple el formato o desborda `PHP_INT_MAX`.
     */
    private static function toCents(string $value): ?int
    {
        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $matches) !== 1) {
            return null;
        }
        $whole = $matches[1];
        $fraction = str_pad($matches[2] ?? '', 2, '0', \STR_PAD_RIGHT);
        $normalized = ltrim($whole . $fraction, '0');
        if ($normalized === '') {
            return 0;
        }
        $int = (int) $normalized;
        return (string) $int === $normalized ? $int : null;
    }
}
