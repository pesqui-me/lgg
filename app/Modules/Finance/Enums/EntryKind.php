<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/** La nature d'une ligne du registre. */
enum EntryKind: string
{
    /** Le solde de départ d'un compte, ou sa correction. */
    case Opening = 'opening';
    /** Un encaissement à la caisse (vente, règlement d'ardoise). */
    case Sale = 'sale';
    /** Un remboursement à la caisse : la ligne est négative. */
    case Refund = 'refund';
    /** Un paiement en ligne encaissé (site, renouvellement au téléphone). */
    case Online = 'online';
    /** Une opération déplacée depuis « À ranger » vers son compte. */
    case Sorted = 'sorted';

    public function label(): string
    {
        return __('finance::finance.entry_kinds.'.$this->value);
    }
}
