<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

use LTPPayments\WooCommerce\Connection\ChargeRequest;
use LTPPayments\WooCommerce\Connection\EncryptionKey;
/**
 * La huella de un cobro para la reutilización estricta (2026-11-19): un HMAC-SHA256 de TODO lo que debe coincidir para que el
 * código de un pedido anterior sirva a este checkout, en lugar de comparar contra el cuerpo guardado.
 *
 * Qué entra: el pagador (nombre, tipo y número de documento, correo, teléfono), el monto y la moneda (lo que se manda a Core, sin
 * las fechas) y las direcciones de facturación y envío del pedido (porque se redirige a un pedido viejo y este se despacha con
 * SUS datos). Antes de calcularla se normaliza (mayúsculas, espacios, formato del teléfono y del documento) para no descartar una
 * reutilización legítima por una diferencia de formato.
 *
 * La descripción NO entra, a diferencia de lo acordado en general: en WooCommerce es «Pedido #<número>» y el pedido nuevo siempre
 * tiene otro número que el viejo, así que incluirla impediría toda reutilización. El código reutilizado es el del pedido viejo,
 * con SU descripción, y eso es lo correcto: el cliente paga ese pedido.
 *
 * Por qué un HMAC y no un hash simple: un número de documento tiene poca entropía y se podría adivinar probando. La clave NO vive en la
 * tabla de cobros: se deriva (`hash_hkdf`) del secreto que el plugin ya resuelve por FL15 (constante, variable de entorno o las
 * *salts* de WordPress). Sin secreto no hay huella (`null`) y, ante la duda, no se reutiliza.
 *
 * La huella no es el dato del pagador, pero se trata como tal (FL10): se guarda junto al cobro y se borra al confirmar el pago o por
 * retención tras vencer, igual que el cuerpo enviado.
 */
final class ChargeFingerprint
{
    /** Separación de dominio: otra función con el mismo secreto daría otra clave. */
    private const KEY_INFO = 'LatinPay-WC-charge-fingerprint-v1';
    /** Los campos de dirección de WooCommerce que entran (sin correo ni teléfono: son del pagador). */
    private const ADDRESS_FIELDS = ['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country'];
    /**
     * @param \Closure(): (string|null) $secret Quien da los bytes del secreto (p. ej. {@see EncryptionKey::bytes()}), o `null` si no hay
     *                                          ninguno. Se llama al calcular, no al construir: la pasarela se crea en cada petición.
     */
    public function __construct(private readonly \Closure $secret)
    {
    }
    /** El secreto del plugin en WordPress (FL15, WC11). */
    public static function forWordPress(): self
    {
        return new self(static fn(): ?string => EncryptionKey::forWordPress()->bytes());
    }
    /** Con un secreto fijo (pruebas), o sin ninguno si es `null`. */
    public static function withSecret(?string $secret): self
    {
        return new self(static fn(): ?string => $secret);
    }
    /**
     * @param array<string, mixed> $billing `WC_Order::get_address('billing')`
     * @param array<string, mixed> $shipping `WC_Order::get_address('shipping')`
     * @return string|null 64 caracteres hexadecimales, o `null` si no hay secreto.
     */
    public function compute(ChargeRequest $request, array $billing, array $shipping): ?string
    {
        $secret = ($this->secret)();
        if ($secret === null || $secret === '') {
            return null;
        }
        $payer = $request->payer;
        $data = ['v' => 1, 'payer' => ['name' => self::text($payer->name), 'document_type' => $payer->documentType === null ? '' : (string) $payer->documentType, 'document' => self::document($payer->document ?? ''), 'email' => self::email($payer->email ?? ''), 'phone' => self::phone($payer->phoneNumber ?? '')], 'amount' => $request->amount->toText(), 'currency' => strtoupper($request->amount->currency()), 'billing' => self::address($billing), 'shipping' => self::address($shipping)];
        $json = json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $key = hash_hkdf('sha256', $secret, 32, self::KEY_INFO);
        return hash_hmac('sha256', $json, $key);
    }
    /**
     * @param array<string, mixed> $address
     * @return array<string, string>
     */
    private static function address(array $address): array
    {
        $normalized = [];
        foreach (self::ADDRESS_FIELDS as $field) {
            $value = $address[$field] ?? '';
            $normalized[$field] = is_scalar($value) ? self::text((string) $value) : '';
        }
        return $normalized;
    }
    /** Sin espacios de más, en mayúsculas y en UTF-8. */
    private static function text(string $value): string
    {
        $collapsed = trim((string) preg_replace('/\s+/u', ' ', $value));
        return function_exists('mb_strtoupper') ? mb_strtoupper($collapsed, 'UTF-8') : strtoupper($collapsed);
    }
    private static function email(string $value): string
    {
        return strtolower(trim($value));
    }
    /** Solo dígitos y el `+` inicial: «+51 999-888-777» y «51999888777» no son lo mismo, pero «999 888 777» y «999-888-777» sí. */
    private static function phone(string $value): string
    {
        return (string) preg_replace('/[^0-9+]/', '', $value);
    }
    private static function document(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $value));
    }
}
