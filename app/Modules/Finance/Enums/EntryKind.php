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
    /** Des espèces remises à la fermeture d'une caisse. */
    case Handover = 'handover';
    /** Un virement ou un dépôt entre deux comptes (une ligne de chaque côté). */
    case Transfer = 'transfer';
    /** Des frais pris au passage (retrait MoMo, versement bancaire). */
    case Fee = 'fee';
    /** L'écart trouvé en comptant le coffre. */
    case Count = 'count';
    /** L'annulation d'une opération : la ligne inverse. */
    case Reversal = 'reversal';
    /** Une dépense payée depuis ce compte. */
    case Expense = 'expense';
    /** Une entrée d'argent hors vente (location de la salle, partenariat…). */
    case Income = 'income';
    /** Un apport du propriétaire. */
    case OwnerIn = 'owner_in';
    /** Un prélèvement du propriétaire. */
    case OwnerOut = 'owner_out';

    public function label(): string
    {
        return __('finance::finance.entry_kinds.'.$this->value);
    }
}
