<?php

declare(strict_types=1);

namespace App\Modules\Finance\Data;

/** Ce qui change dans une dépense corrigée ; null : ce champ reste comme avant. */
final readonly class CorrectionInput
{
    public function __construct(
        public string $reason,
        public ?int $by,
        public bool $direction = false,
        public ?string $accountId = null,
        public ?string $categoryId = null,
        public ?string $amount = null,
        /** AAAA-MM-JJ, dans le fuseau de la salle. */
        public ?string $date = null,
    ) {}
}
