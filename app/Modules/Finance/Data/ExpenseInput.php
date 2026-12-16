<?php

declare(strict_types=1);

namespace App\Modules\Finance\Data;

use App\Modules\Finance\Enums\ExpenseKind;

/** Ce qu'on saisit dans Trésorerie › Dépenses. */
final readonly class ExpenseInput
{
    /**
     * @param  array<int, int>  $shares
     */
    public function __construct(
        public ExpenseKind $kind,
        /** La salle de la dépense (celle où on est). */
        public int $branchId,
        /** Le compte avec lequel on a payé (ou qui reçoit l'entrée). */
        public string $accountId,
        /** Montant tel que saisi (« 145 000 »). */
        public string $amount,
        /** Jour au format AAAA-MM-JJ, dans le fuseau de la salle ; vide : aujourd'hui. */
        public string $date = '',
        /** La catégorie (dépense, entrée) ; vide pour un apport ou un prélèvement. */
        public string $categoryId = '',
        public string $label = '',
        public string $payee = '',
        public string $note = '',
        /** La photo du justificatif, telle qu'envoyée. */
        public ?string $photo = null,
        /** Répartition : salle => pourcentage (total 100) ; vide : toute la dépense à la salle. */
        public array $shares = [],
        public ?int $by = null,
        /** La direction : apport et prélèvement, date plus ancienne, en main de quelqu'un d'autre. */
        public bool $direction = false,
        /** La demande accordée que cette dépense paie (circuit « demander avant »). */
        public ?string $requestId = null,
        /** L'échéance d'une dépense qui revient que l'on paie : la dépense qui revient, et le mois (AAAA-MM). */
        public ?string $recurringId = null,
        public string $recurringMonth = '',
    ) {}
}
