<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Sales\Enums\ReceiptFormat;

/**
 * L'en-tête et le pied du reçu d'une salle, tels qu'ils s'impriment (réglages déjà résolus).
 */
final readonly class ReceiptLayout
{
    public function __construct(
        public ReceiptFormat $format,
        /** Le nom en tête du reçu (réglage, sinon le nom de l'organisation). */
        public string $name,
        /** La salle, et son adresse s'il y en a une. */
        public string $place,
        public string $phone,
        /** L'IFU (identifiant fiscal), vide s'il n'est pas réglé. */
        public string $taxId,
        public string $footer,
        /** Le reçu part tout seul par e-mail au client qui a une adresse. */
        public bool $emailAuto,
        public ?string $logoUrl = null,
    ) {}
}
