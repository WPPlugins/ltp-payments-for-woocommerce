<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Http;

/** Una respuesta HTTP tal cual llegó. Los nombres de cabecera van en minúscula. */
final readonly class HttpResponse
{
    /**
     * @param array<string, string> $headers Nombres en minúscula.
     */
    public function __construct(public int $status, public array $headers, public string $body)
    {
    }
    public function header(string $name): ?string
    {
        $lower = strtolower($name);
        if (isset($this->headers[$lower])) {
            return $this->headers[$lower];
        }
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $lower) {
                return $value;
            }
        }
        return null;
    }
}
