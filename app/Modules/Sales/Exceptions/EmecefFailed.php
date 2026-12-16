<?php

declare(strict_types=1);

namespace App\Modules\Sales\Exceptions;

use RuntimeException;

/** L'e-MECeF a refusé la demande, ou n'a pas répondu. Le message vient de la DGI quand elle en donne un. */
final class EmecefFailed extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
