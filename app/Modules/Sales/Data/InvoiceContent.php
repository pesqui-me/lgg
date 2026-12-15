<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

/**
 * Ce qu'une facture recopie de la vente au moment de l'émission, dans la langue de la salle :
 * lignes, remise, retours, total net, montant en lettres, mention du paiement, en-tête de la salle.
 */
final readonly class InvoiceContent
{
    /**
     * @param  list<array{label: string, detail: list<string>, amount_minor: int}>  $lines
     * @param  array{name: string, place: string, phone: string, tax_id: string, footer: string}  $issuer
     */
    public function __construct(
        public array $lines,
        public int $totalMinor,
        public string $currency,
        public ?string $words,
        public ?string $paymentNote,
        public array $issuer,
        /** Le client de la salle pour qui l'entreprise paie : « Koffi Mensah (LG000231) ». */
        public ?string $beneficiary,
        public string $locale,
    ) {}
}
