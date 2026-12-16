<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

/**
 * Le reçu d'une vente (ou le relevé d'une ardoise), prêt à imprimer, à montrer en ligne ou à
 * envoyer : textes déjà écrits dans la langue du reçu.
 */
final readonly class Receipt
{
    /**
     * @param  list<array{label: string, amount: string, sub: list<string>}>  $lines
     * @param  list<array{label: string, amount: string, sub: string}>  $adjustments  remise, avoir d'un changement de formule
     * @param  list<array{label: string, amount: string}>  $payments
     */
    public function __construct(
        public ReceiptLayout $layout,
        public string $saleId,
        public string $reference,
        public string $when,
        public string $cashier,
        public string $client,
        public ?string $clientEmail,
        public array $lines,
        public array $adjustments,
        public string $total,
        public array $payments,
        public string $rest,
        public ?string $words,
        public bool $refunded,
        /** Annulée par le vendeur dans les 15 minutes. */
        public bool $cancelled,
        /** Déjà imprimé : la prochaine impression est un duplicata. */
        public int $prints,
        /** Le lien du reçu en ligne (QR code, WhatsApp, e-mail), sans connexion. */
        public string $link,
        public string $approver,
        public string $locale,
        /** Le titre du papier (« Ardoise ») ; null : « Reçu ». */
        public ?string $title = null,
        /** Le libellé du total (« Pris ») ; null : « Total ». */
        public ?string $totalLabel = null,
        /** Un tampon sous les paiements (« Soldée »). */
        public ?string $stamp = null,
        /** La phrase au-dessus du papier en ligne ; null : celle du reçu. */
        public ?string $intro = null,
        /** La phrase sous le QR ; null : celle du reçu. */
        public ?string $scan = null,
    ) {}

    public function isCopy(): bool
    {
        return $this->prints > 0;
    }
}
