<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/** Un badge d'équipe passé au scan : qui, arrivée ou départ, et depuis quand il était là. */
final readonly class PassageStaff
{
    public function __construct(
        public string $name,
        public bool $arriving,
        public CarbonImmutable $at,
        /** Pour un départ : l'arrivée du jour qu'il termine. */
        public ?CarbonImmutable $since = null,
        /** Badge relu dans la minute : rien de plus n'est noté. */
        public bool $repeat = false,
    ) {}
}
