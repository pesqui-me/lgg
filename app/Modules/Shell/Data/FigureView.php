<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

use App\Support\Home\Figure;

/**
 * Un chiffre prêt à afficher : sa valeur, le jour habituel et l'écart en pour cent.
 */
final readonly class FigureView
{
    public function __construct(
        public Figure $figure,
        public string $label,
        public string $value,
        public ?int $usual,
        public ?string $usualText,
        /** Écart avec l'habituel, en % arrondi ; null sans historique ou habituel nul. */
        public ?int $delta,
    ) {}
}
