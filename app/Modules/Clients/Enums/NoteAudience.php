<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

use Illuminate\Support\Facades\Gate;

/**
 * Qui lit une note : toute l'équipe, les coachs (une blessure, un programme : pas besoin que
 * l'accueil le lise), ou la direction (un litige). L'auteur lit toujours ses propres notes.
 */
enum NoteAudience: string
{
    case Team = 'team';
    case Coaches = 'coaches';
    case Management = 'management';

    /** La permission qu'il faut pour lire ces notes (aucune pour toute l'équipe). */
    public function ability(): ?string
    {
        return match ($this) {
            self::Team => null,
            self::Coaches => 'clients.coach_notes',
            self::Management => 'clients.merge',
        };
    }

    /**
     * Les publics que la personne connectée peut lire.
     *
     * @return list<self>
     */
    public static function readable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $a): bool => $a->ability() === null || Gate::allows($a->ability())));
    }

    /**
     * Les publics pour lesquels la personne connectée peut écrire : toute l'équipe et les coachs
     * pour tous ; la direction seulement pour qui la lit.
     *
     * @return list<self>
     */
    public static function writable(): array
    {
        return Gate::allows(self::Management->ability() ?? '') ? self::cases() : [self::Team, self::Coaches];
    }
}
