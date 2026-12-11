<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

/**
 * Dónde guarda {@see CheckoutKeyResolver} las llaves de webhook y su control de refresco, entre peticiones. Es un solo texto
 * opaco que escribe el SDK (JSON): basta una opción del CMS (`get_option`/`update_option` en WordPress), una fila o un archivo.
 *
 * No se le exige que sea atómico (la interfaz solo lee y escribe el texto entero), y entonces gana la última escritura. Con
 * dos peticiones a la vez puede pasar que (a) las dos pidan la lista a Core (el límite de frecuencia se salta una vez), o
 * (b) una pise lo que acaba de guardar la otra: se pierde una caché negativa o una lista recién pedida, y vuelve la anterior.
 * {@see CheckoutKeyResolver} relee el almacén tras hablar con Core para achicar esa ventana, pero no la cierra. Nada de eso
 * hace aceptar una llave vencida (la vigencia se comprueba en cada aviso); como mucho cuesta una petición más a Core o un
 * `unknown_key_id` (503) que LatinPay reintenta. Un fallo del almacén se PROPAGA al integrador (spec/behavior/05, «Errores
 * que no son un resultado»).
 */
interface WebhookKeyStore
{
    /** El último texto guardado, o `null` si no hay nada. */
    public function load(): ?string;
    public function save(string $state): void;
}
