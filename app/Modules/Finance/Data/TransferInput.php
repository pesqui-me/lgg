<?php

declare(strict_types=1);

namespace App\Modules\Finance\Data;

/** Un virement ou un dépôt tel que saisi. */
final readonly class TransferInput
{
    public function __construct(
        public string $fromAccountId,
        public string $toAccountId,
        /** Montant tel que saisi (« 126 500 »). */
        public string $amount,
        /** Frais pris sur le compte de départ, vide pour aucun. */
        public string $fee = '',
        /** Pas encore arrivé (dépôt à la banque, envoi MoMo) : « en route » jusqu'à ce qu'on le marque arrivé. */
        public bool $inTransit = false,
        public string $note = '',
        public ?int $by = null,
        /** La direction peut vider l'« en main » de quelqu'un d'autre ; sinon seulement le sien. */
        public bool $direction = false,
    ) {}
}
