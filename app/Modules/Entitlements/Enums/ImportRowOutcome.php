<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

/**
 * Ce que devient une ligne d'un fichier d'abonnements : vérifiée (à reprendre, homonymes à
 * départager, à corriger, laissée de côté), puis reprise.
 */
enum ImportRowOutcome: string
{
    case Ready = 'ready';
    /** Plusieurs fiches portent ce nom : l'équipe choisit la bonne. */
    case Choose = 'choose';
    case Error = 'error';
    /** Déjà dans NOGYM, déjà fini, en double dans le fichier, ou formule écartée. */
    case Ignored = 'ignored';
    case Imported = 'imported';
}
