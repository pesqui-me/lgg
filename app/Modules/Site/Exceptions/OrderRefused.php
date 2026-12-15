<?php

declare(strict_types=1);

namespace App\Modules\Site\Exceptions;

use App\Support\I18n\Translate;
use DomainException;

final class OrderRefused extends DomainException
{
    /** La raison, pour que l'écran réagisse (retirer le code, proposer « Activer quand même »). */
    public string $reason = '';

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        $refused = new self(Translate::text('site::site.errors.'.$reason, $replace));
        $refused->reason = $reason;

        return $refused;
    }
}
