<?php

declare(strict_types=1);

namespace App\Modules\Organization\Enums;

/**
 * Niveaux où un réglage peut être surchargé, du plus large au plus précis.
 * Le niveau Installation (licence, .env) n'est pas modifiable dans l'interface.
 */
enum SettingScope: string
{
    case Organization = 'organization';
    case Branch = 'branch';
    case Person = 'person';

    /** Plus le rang est élevé, plus le niveau est précis. */
    public function rank(): int
    {
        return match ($this) {
            self::Organization => 1,
            self::Branch => 2,
            self::Person => 3,
        };
    }

    /** Ce niveau a-t-il le droit de surcharger un réglage modifiable jusqu'à $lowest ? */
    public function canOverride(self $lowest): bool
    {
        return $this->rank() <= $lowest->rank();
    }

    public function requiresId(): bool
    {
        return $this !== self::Organization;
    }
}
