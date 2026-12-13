<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

/**
 * Refus lié au poste d'accueil partagé ou au code de poste, avec un message à afficher.
 */
final class StationRefused extends DomainException
{
    private function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    /**
     * @param  array<string, int|string>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self(Translate::text('identity::station.errors.'.$reason, $replace), $reason);
    }
}
