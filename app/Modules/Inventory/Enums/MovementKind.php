<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Enums;

use App\Support\I18n\Translate;

/** Ce qui fait bouger le stock d'une salle. Le stock est la somme de ces mouvements. */
enum MovementKind: string
{
    /** Marchandise reçue d'un fournisseur, avec son coût. */
    case Receipt = 'receipt';
    /** Écart trouvé à l'inventaire (ou « compté, juste » quand la quantité est 0). */
    case Count = 'count';

    public function label(): string
    {
        return Translate::text('inventory::inventory.kinds.'.$this->value);
    }
}
