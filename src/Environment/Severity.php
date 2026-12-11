<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/** Cómo se presenta un hallazgo: `notice-error` o `notice-warning` en WordPress. */
enum Severity : string
{
    case Error = 'error';
    case Warning = 'warning';
}
