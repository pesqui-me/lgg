<?php

declare(strict_types=1);

namespace App\Modules\Finance\Data;

use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;

/** Ce que la direction saisit pour créer ou modifier un compte. */
final readonly class AccountInput
{
    public function __construct(
        public AccountKind $kind,
        /** Nom dans la langue de la personne ; vide : le nom de l'opérateur ou du type. */
        public string $name = '',
        /** Null : compte commun à toutes les salles. */
        public ?int $branchId = null,
        public ?AccountProvider $provider = null,
        /** Numéro de téléphone ou de compte. */
        public string $detail = '',
        /** Compte commun : les gérants le voient aussi. */
        public bool $managersSee = true,
        /** À la création seulement : le solde de départ tel que saisi (« 350 000 »), vide pour 0. */
        public string $opening = '',
        public ?int $by = null,
    ) {}
}
