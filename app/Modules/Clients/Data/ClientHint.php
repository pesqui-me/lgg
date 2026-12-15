<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

/**
 * Ce qu'une ligne d'un fichier repris d'un autre logiciel dit d'un client : son code (NOGYM ou
 * ancien), son téléphone, son nom complet. Chaque valeur peut manquer.
 */
final readonly class ClientHint
{
    public function __construct(
        public ?string $code = null,
        public ?string $phone = null,
        public ?string $name = null,
    ) {}
}
