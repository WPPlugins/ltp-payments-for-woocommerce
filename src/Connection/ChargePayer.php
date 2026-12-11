<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Quien paga. El nombre es obligatorio; el tipo de documento y el número van JUNTOS o ninguno (FL10).
 *
 * No se validan dígitos del documento: Core manda y su error por campo se muestra en el checkout (diseño §7.9).
 */
final readonly class ChargePayer
{
    /** Tipos de documento de Core: 1 DNI, 6 RUC, 4 Carné de Extranjería. */
    public const DOCUMENT_TYPES = [1, 4, 6];
    /**
     * @throws InvalidChargeRequest
     */
    public function __construct(public string $name, public ?string $email = null, public ?string $phoneNumber = null, public ?int $documentType = null, public ?string $document = null)
    {
        if (trim($name) === '') {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('El nombre del pagador es obligatorio.');
        }
        if (($documentType === null) !== ($document === null)) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('El tipo de documento y el número van juntos.');
        }
        if ($documentType !== null && !in_array($documentType, self::DOCUMENT_TYPES, \true)) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('Tipo de documento no válido (1 DNI, 4 CE, 6 RUC).');
        }
        if ($document !== null && trim($document) === '') {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('El número de documento no puede estar vacío.');
        }
    }
    /**
     * El pagador como mapa con los nombres de la API; omite lo que no se informó.
     *
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        return array_filter(['name' => $this->name, 'email' => $this->email, 'phone_number' => $this->phoneNumber, 'document_type' => $this->documentType, 'document' => $this->document], static fn(string|int|null $value): bool => $value !== null);
    }
    /**
     * @param array<mixed> $data
     * @throws InvalidChargeRequest Si falta el nombre o un campo tiene otro tipo.
     */
    public static function fromArray(array $data): self
    {
        $name = $data['name'] ?? null;
        $email = $data['email'] ?? null;
        $phone = $data['phone_number'] ?? null;
        $documentType = $data['document_type'] ?? null;
        $document = $data['document'] ?? null;
        if (!is_string($name) || $email !== null && !is_string($email) || $phone !== null && !is_string($phone) || $documentType !== null && !is_int($documentType) || $document !== null && !is_string($document)) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('El pagador guardado tiene campos con un tipo inesperado.');
        }
        return new self($name, $email, $phone, $documentType, $document);
    }
}
