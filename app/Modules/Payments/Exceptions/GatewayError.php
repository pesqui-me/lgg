<?php

declare(strict_types=1);

namespace App\Modules\Payments\Exceptions;

use App\Modules\Payments\Enums\Provider;
use RuntimeException;
use Throwable;

/**
 * Le fournisseur n'a pas répondu comme prévu (réseau, clé refusée, réponse illisible).
 */
final class GatewayError extends RuntimeException
{
    public static function from(Provider $provider, string $step, ?Throwable $previous = null, ?int $status = null): self
    {
        return new self(sprintf('%s : échec à l\'étape %s%s.', $provider->label(), $step, $status !== null ? " (HTTP {$status})" : ''), 0, $previous);
    }
}
