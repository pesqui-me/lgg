<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Data;

use App\Support\Notifications\Rule;

/**
 * Une règle telle qu'elle s'applique à un niveau (organisation ou succursale), pour l'écran
 * des règles.
 */
final readonly class RuleRow
{
    public function __construct(
        public string $label,
        public Rule $rule,
        public bool $overridden,
    ) {}
}
