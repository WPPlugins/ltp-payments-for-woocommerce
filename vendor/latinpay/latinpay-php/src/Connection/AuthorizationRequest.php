<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Connection;

/**
 * Lo que devuelve {@see \LatinPay\StoreConnection::start()}: la URL a la que se redirige el navegador del comerciante y el
 * estado pendiente que la tienda guarda en la sesión del administrador (hasta 30 minutos, spec/behavior/08, §2).
 *
 * El `codeVerifier` es secreto: no va en la URL, no se registra y solo se usa en el canje. No sale en `var_dump`.
 */
final readonly class AuthorizationRequest
{
    public function __construct(
        public string $url,
        public string $state,
        #[\SensitiveParameter]
        public string $codeVerifier,
        public string $codeChallenge
    )
    {
    }
    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['url' => $this->url, 'state' => $this->state, 'codeVerifier' => '***', 'codeChallenge' => $this->codeChallenge];
    }
}
