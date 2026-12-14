<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/**
 * Ce que devient une ligne d'un fichier importé : vérifiée (prête, doublon, erreur), puis traitée
 * (fiche créée, fiche existante complétée, ligne écartée).
 */
enum ImportOutcome: string
{
    case Ready = 'ready';
    case Duplicate = 'duplicate';
    case Error = 'error';
    case Created = 'created';
    case Completed = 'completed';
    case Skipped = 'skipped';

    public function isPending(): bool
    {
        return $this === self::Ready || $this === self::Duplicate;
    }

    /** Une ligne qui figure au rapport des lignes non importées. */
    public function isLeftOut(): bool
    {
        return $this === self::Error || $this === self::Skipped || $this === self::Duplicate;
    }
}
