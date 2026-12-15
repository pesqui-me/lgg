<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Allumer ou éteindre, pour une succursale, un rôle prévenu par une règle de notification.
 * Sert aux grilles « Qui est prévenu » des modules (ex. Réglages › Abonnements) ; les autres
 * réglages d'une règle restent dans Notifications › Règles.
 */
interface RuleSwitches
{
    /**
     * Rôles prévenus par cette règle dans la succursale ; vide si la règle est coupée.
     *
     * @return list<string>
     */
    public function roles(string $code, int $branchId): array;

    /** Retirer le dernier rôle coupe la règle ; en ajouter un la rallume. */
    public function set(string $code, int $branchId, string $role, bool $on, ?int $by = null): void;
}
