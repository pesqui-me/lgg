<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/**
 * Les invités d'un membre ce mois-ci : inclus dans sa formule, déjà venus, et le dernier jour.
 */
final readonly class GuestRule
{
    public function __construct(
        public int $allowed,
        public int $used,
        public ?CarbonImmutable $lastOn = null,
    ) {}

    public function left(): int
    {
        return max(0, $this->allowed - $this->used);
    }
}
