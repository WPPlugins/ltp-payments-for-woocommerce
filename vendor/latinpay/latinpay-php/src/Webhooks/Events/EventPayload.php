<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks\Events;

/** @internal Lectura de campos externos sin conversiones implícitas ni datos del aviso en los errores. */
final readonly class EventPayload
{
    /** @param array<string, mixed> $payload */
    public function __construct(private string $type, private array $payload)
    {
    }
    public function text(string $key): string
    {
        $value = $this->payload[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new \UnexpectedValueException(sprintf('%s: falta «%s» o no es texto.', $this->type, $key));
        }
        return $value;
    }
    /** El campo puede faltar o ser `null` (Core lo arma así, p. ej. `due_date`); si trae algo, tiene que ser texto. */
    public function optionalText(string $key): ?string
    {
        $value = $this->payload[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || $value === '') {
            throw new \UnexpectedValueException(sprintf('%s: «%s» no es texto.', $this->type, $key));
        }
        return $value;
    }
    public function boolean(string $key): bool
    {
        $value = $this->payload[$key] ?? null;
        if (!is_bool($value)) {
            throw new \UnexpectedValueException(sprintf('%s: falta «%s» o no es booleano.', $this->type, $key));
        }
        return $value;
    }
    public function object(string $key): self
    {
        $value = $this->payload[$key] ?? null;
        if (!is_array($value) || array_is_list($value)) {
            throw new \UnexpectedValueException(sprintf('%s: falta «%s» o no es un objeto.', $this->type, $key));
        }
        $object = [];
        foreach ($value as $field => $item) {
            if (!is_string($field)) {
                throw new \UnexpectedValueException(sprintf('%s: «%s» no es un objeto válido.', $this->type, $key));
            }
            $object[$field] = $item;
        }
        return new self($this->type . '.' . $key, $object);
    }
    public function expectText(string $key, string $expected): void
    {
        if ($this->text($key) !== $expected) {
            throw new \UnexpectedValueException(sprintf('%s: «%s» no tiene el valor esperado.', $this->type, $key));
        }
    }
}
