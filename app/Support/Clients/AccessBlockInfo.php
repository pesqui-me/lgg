<?php

declare(strict_types=1);

namespace App\Support\Clients;

use Carbon\CarbonImmutable;

/**
 * Un accès bloqué, tel que l'accueil doit le lire : le motif, le conseil, qui l'a bloqué et
 * depuis quand. Textes déjà traduits.
 */
final readonly class AccessBlockInfo
{
    /**
     * @param  string  $reason  « Badge prêté »
     * @param  string  $advice  ce que fait l'accueil quand le client se présente
     * @param  string|null  $by  qui a bloqué
     * @param  CarbonImmutable  $since  le jour du blocage, dans le fuseau de la succursale
     * @param  string  $branch  la succursale où le blocage a été posé
     */
    public function __construct(
        public string $reason,
        public string $advice,
        public ?string $by,
        public CarbonImmutable $since,
        public string $branch,
    ) {}
}
