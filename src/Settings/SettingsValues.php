<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Settings;

/**
 * Los ajustes del comerciante YA LEÍDOS, con tipos, saneados y dentro de sus límites. Es la parte pura de `Settings`:
 * `fromStored()` recibe lo que WooCommerce guardó (texto: `yes`/`no`, números como texto) y nunca falla; un valor ausente, de
 * otro tipo o fuera de rango cae a su valor por defecto o a su límite más cercano.
 *
 * No hay selector de entorno (C6) ni ajuste de comisión (FL9: llega en la fase F8).
 */
final readonly class SettingsValues
{
    public const MIN_VALIDITY_HOURS = 1;
    public const MAX_VALIDITY_HOURS = 72;
    public const DEFAULT_VALIDITY_HOURS = 24;
    public const TITLE_MAX_LENGTH = 100;
    public const DESCRIPTION_MAX_LENGTH = 500;
    public function __construct(public bool $enabled, public string $title, public string $description, public int $validityHours, public \LTPPayments\WooCommerce\Settings\WaitingStatus $waitingStatus, public bool $deleteDataOnUninstall)
    {
    }
    /**
     * @param array<mixed> $stored Lo guardado en `woocommerce_ltp_payments_settings`.
     * @param string $defaultTitle El título si no hay uno válido (ya traducido).
     * @param string $defaultDescription La descripción si no hay una (ya traducida).
     */
    public static function fromStored(array $stored, string $defaultTitle, string $defaultDescription): self
    {
        $title = self::text($stored['title'] ?? null, self::TITLE_MAX_LENGTH);
        $description = array_key_exists('description', $stored) ? self::text($stored['description'], self::DESCRIPTION_MAX_LENGTH) : $defaultDescription;
        return new self(($stored['enabled'] ?? 'no') === 'yes', $title !== '' ? $title : $defaultTitle, $description, self::clampValidityHours($stored['validity_hours'] ?? null), \LTPPayments\WooCommerce\Settings\WaitingStatus::fromSetting($stored['waiting_status'] ?? null), ($stored['delete_data_on_uninstall'] ?? 'no') === 'yes');
    }
    /**
     * La vigencia que escribió el administrador, o `null` si no es un entero de 1 a 72. Para VALIDAR al guardar y mostrar el
     * error (no se corrige en silencio lo que el administrador acaba de escribir).
     */
    public static function parseValidityHours(mixed $raw): ?int
    {
        if (is_int($raw)) {
            $hours = $raw;
        } elseif (is_string($raw) && preg_match('/^\s*\d{1,4}\s*$/D', $raw) === 1) {
            $hours = (int) trim($raw);
        } else {
            return null;
        }
        return $hours >= self::MIN_VALIDITY_HOURS && $hours <= self::MAX_VALIDITY_HOURS ? $hours : null;
    }
    /**
     * La vigencia al LEER lo guardado: ausente o ilegible → 24 h; fuera de rango → el límite más cercano.
     */
    public static function clampValidityHours(mixed $stored): int
    {
        if (is_string($stored) && preg_match('/^\s*-?\d{1,9}\s*$/D', $stored) === 1) {
            $stored = (int) trim($stored);
        }
        if (!is_int($stored)) {
            return self::DEFAULT_VALIDITY_HOURS;
        }
        return max(self::MIN_VALIDITY_HOURS, min(self::MAX_VALIDITY_HOURS, $stored));
    }
    /** Texto plano de una línea: sin etiquetas, con los espacios colapsados y recortado a `$max` caracteres. */
    private static function text(mixed $value, int $max): string
    {
        if (!is_string($value)) {
            return '';
        }
        $clean = trim((string) preg_replace('/\s+/u', ' ', \wp_strip_all_tags($value)));
        return mb_substr($clean, 0, $max);
    }
}
