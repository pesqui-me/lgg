<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Où en est un client dans une succursale, en une ligne (« actif, 23 jours », « expiré le 30 nov. »).
 */
final readonly class ClientStatus
{
    /**
     * @param  string  $tone  success, warning, danger ou neutral
     */
    public function __construct(
        public string $label,
        public string $tone,
    ) {}
}
