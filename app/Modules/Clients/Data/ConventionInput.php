<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

/** Ce que la direction saisit pour une convention (le nom dans la langue de l'écran). */
final readonly class ConventionInput
{
    public function __construct(
        public string $name,
        public string $badge,
        public string $color,
        public bool $asksReference = false,
    ) {}
}
