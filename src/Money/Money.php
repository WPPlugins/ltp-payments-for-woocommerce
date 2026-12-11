<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Money;

/**
 * Un importe en una moneda: céntimos enteros por dentro, texto con 2 decimales por fuera. Nunca `float`.
 *
 * Money es el ÚNICO sitio con el mínimo (8.00) y con la conversión desde el total de WooCommerce. Esa duplicación de
 * reglas de Core se asume y se limita a ocultar el método de pago a tiempo (DECISIONES PH5); Core sigue siendo la
 * autoridad y su error es el que se muestra.
 *
 * Money no depende del SDK: la lista de monedas soportadas la entrega `Connection` y se inyecta en
 * {@see self::isSupportedBy()}.
 */
final readonly class Money
{
    /** Mínimo por cobro: 8.00 (DECISIONES §5.2). */
    public const MINIMUM_CENTS = 800;
    /** 15 dígitos enteros y 2 decimales: cabe holgado en un `int` aunque se sumen varios. */
    public const MAX_CENTS = 99999999999999999;
    private function __construct(private int $cents, private string $currency)
    {
    }
    /**
     * @throws InvalidMoney Si los céntimos son negativos o demasiado grandes, o la moneda no es un código de 3 letras.
     */
    public static function fromCents(int $cents, string $currency): self
    {
        if ($cents < 0) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('Un importe no puede ser negativo.', \LTPPayments\WooCommerce\Money\InvalidMoney::NEGATIVE);
        }
        if ($cents > self::MAX_CENTS) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('El importe es demasiado grande.', \LTPPayments\WooCommerce\Money\InvalidMoney::TOO_LARGE);
        }
        return new self($cents, self::normalizeCurrency($currency));
    }
    /**
     * Desde texto decimal con punto («350», «350.5», «350.00», «350.0000»).
     *
     * Los decimales sobrantes solo se aceptan si son ceros (WooCommerce guarda los totales con los decimales de la
     * tienda, p. ej. «350.0000»). «10.005» NO se redondea: es un error explícito.
     *
     * @throws InvalidMoney
     */
    public static function fromText(string $amount, string $currency): self
    {
        $currency = self::normalizeCurrency($currency);
        if (preg_match('/^(\d+)(?:\.(\d+))?$/D', $amount, $matches) !== 1) {
            if (preg_match('/^-\s*\d/', $amount) === 1) {
                throw new \LTPPayments\WooCommerce\Money\InvalidMoney('Un importe no puede ser negativo.', \LTPPayments\WooCommerce\Money\InvalidMoney::NEGATIVE);
            }
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney(sprintf('«%s» no es un importe decimal con punto.', \LTPPayments\WooCommerce\Money\InvalidMoney::excerpt($amount)), \LTPPayments\WooCommerce\Money\InvalidMoney::NOT_A_NUMBER);
        }
        $whole = ltrim($matches[1], '0');
        if (strlen($whole) > 15) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('El importe es demasiado grande.', \LTPPayments\WooCommerce\Money\InvalidMoney::TOO_LARGE);
        }
        $decimals = $matches[2] ?? '';
        $significant = rtrim($decimals, '0');
        if (strlen($significant) > 2) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney(sprintf('«%s» no se puede representar con 2 decimales.', \LTPPayments\WooCommerce\Money\InvalidMoney::excerpt($amount)), \LTPPayments\WooCommerce\Money\InvalidMoney::TOO_MANY_DECIMALS);
        }
        $cents = (int) ($whole === '' ? '0' : $whole) * 100 + (int) str_pad($significant, 2, '0');
        return new self($cents, $currency);
    }
    /**
     * Desde el total de un pedido de WooCommerce, que llega como texto, entero o (menos común) `float`.
     *
     * Nunca redondea en silencio: lo que no sea representable en 2 decimales es un error.
     *
     * @throws InvalidMoney
     */
    public static function fromWooCommerceTotal(string|int|float $total, string $currency): self
    {
        if (is_string($total)) {
            return self::fromText($total, $currency);
        }
        if (is_int($total)) {
            if ($total < 0) {
                throw new \LTPPayments\WooCommerce\Money\InvalidMoney('Un importe no puede ser negativo.', \LTPPayments\WooCommerce\Money\InvalidMoney::NEGATIVE);
            }
            if ($total > intdiv(self::MAX_CENTS, 100)) {
                throw new \LTPPayments\WooCommerce\Money\InvalidMoney('El importe es demasiado grande.', \LTPPayments\WooCommerce\Money\InvalidMoney::TOO_LARGE);
            }
            return new self($total * 100, self::normalizeCurrency($currency));
        }
        return self::fromFloat($total, $currency);
    }
    /** @throws InvalidMoney */
    private static function fromFloat(float $total, string $currency): self
    {
        if (!is_finite($total)) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('El importe no es un número finito.', \LTPPayments\WooCommerce\Money\InvalidMoney::NOT_FINITE);
        }
        if ($total < 0.0) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('Un importe no puede ser negativo.', \LTPPayments\WooCommerce\Money\InvalidMoney::NEGATIVE);
        }
        // Por encima de 1e12 un `float` ya no distingue céntimos.
        if ($total >= 1000000000000.0) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('El importe es demasiado grande.', \LTPPayments\WooCommerce\Money\InvalidMoney::TOO_LARGE);
        }
        // El ruido binario de un `float` (19.99 es 19.989999999999998…) es de ~1e-13 céntimos; un tercer decimal real
        // (19.995) está a 0.5 céntimos. La tolerancia separa lo uno de lo otro sin redondear nada.
        $scaled = $total * 100;
        $cents = (int) round($scaled);
        if (abs($scaled - $cents) > 1.0E-6) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney(sprintf('%s no se puede representar con 2 decimales.', (string) $total), \LTPPayments\WooCommerce\Money\InvalidMoney::TOO_MANY_DECIMALS);
        }
        return new self($cents, self::normalizeCurrency($currency));
    }
    public function cents(): int
    {
        return $this->cents;
    }
    public function currency(): string
    {
        return $this->currency;
    }
    /** «350.00»: siempre 2 decimales, punto decimal, sin separador de miles. */
    public function toText(): string
    {
        return sprintf('%d.%02d', intdiv($this->cents, 100), $this->cents % 100);
    }
    /**
     * @throws InvalidMoney Si las monedas difieren o la suma se sale de rango.
     */
    public function add(self $other): self
    {
        $this->assertSameCurrency($other);
        $sum = $this->cents + $other->cents;
        if ($sum > self::MAX_CENTS) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('El importe es demasiado grande.', \LTPPayments\WooCommerce\Money\InvalidMoney::TOO_LARGE);
        }
        return new self($sum, $this->currency);
    }
    /**
     * -1, 0 o 1.
     *
     * @throws InvalidMoney Si las monedas difieren: comparar PEN con USD no tiene sentido.
     */
    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);
        return $this->cents <=> $other->cents;
    }
    /** Misma moneda y mismos céntimos. Monedas distintas son «no iguales», no un error. */
    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->cents === $other->cents;
    }
    public function meetsMinimum(): bool
    {
        return $this->cents >= self::MINIMUM_CENTS;
    }
    /**
     * @param list<string> $supportedCurrencies Los códigos que entrega `Connection` desde el enum del SDK.
     */
    public function isSupportedBy(array $supportedCurrencies): bool
    {
        return in_array($this->currency, $supportedCurrencies, \true);
    }
    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('No se pueden combinar monedas distintas.', \LTPPayments\WooCommerce\Money\InvalidMoney::CURRENCY_MISMATCH);
        }
    }
    private static function normalizeCurrency(string $currency): string
    {
        $code = strtoupper($currency);
        if (preg_match('/^[A-Z]{3}$/D', $code) !== 1) {
            throw new \LTPPayments\WooCommerce\Money\InvalidMoney('La moneda debe ser un código de 3 letras.', \LTPPayments\WooCommerce\Money\InvalidMoney::INVALID_CURRENCY);
        }
        return $code;
    }
}
