<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Sales\Enums\InvoiceKind;

/**
 * Une facture, un avoir ou un pro-forma prêt à montrer (page A4, lien en ligne, e-mail, aperçu avant
 * l'émission) : textes et montants déjà écrits dans la langue de la facture.
 */
final readonly class InvoicePaper
{
    /**
     * @param  array{name: string, place: string, phone: string, tax_id: string, footer: string}  $issuer
     * @param  list<array{label: string, detail: list<string>, amount: string}>  $lines
     * @param  array{code: string, nim: string, counters: string, at: string, qr: string}|null  $emecef
     */
    public function __construct(
        public InvoiceKind $kind,
        /** « CAL-F-2026-0007 » ; dans l'aperçu, le numéro à venir (« CAL-F-2026-… »). */
        public string $reference,
        public string $date,
        public array $issuer,
        public ?string $logoUrl,
        public string $customerName,
        public ?string $customerTaxId,
        public ?string $customerAddress,
        public ?string $customerEmail,
        public ?string $beneficiary,
        public array $lines,
        public string $total,
        public ?string $words,
        public ?string $paymentNote,
        /** Sur un avoir : « Annule la facture CAL-F-2026-0007 du 15/12/2026. » */
        public ?string $cancels,
        public ?string $reason,
        /** Sur une facture annulée : « Annulée par l'avoir CAL-A-2026-0001 du 16/12/2026. » */
        public ?string $cancelledBy,
        /** Le lien en ligne (QR code) ; vide dans l'aperçu. */
        public string $link,
        public string $locale,
        public bool $preview = false,
        /** Sur un pro-forma : « Valable jusqu'au 14/01/2027. Rien n'est encore payé. » */
        public ?string $validity = null,
        /** Sur un pro-forma vendu : « Vendu le 20/12/2026 · reçu CAL-000431. » */
        public ?string $soldAs = null,
        /** Sur un pro-forma passé sa date sans être vendu. */
        public bool $expired = false,
        /** Facture normalisée par l'e-MECeF : code MECeF/DGI, NIM, compteurs, date et heure, QR code de la DGI. */
        public ?array $emecef = null,
    ) {}
}
