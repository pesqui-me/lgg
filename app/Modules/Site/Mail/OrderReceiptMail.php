<?php

declare(strict_types=1);

namespace App\Modules\Site\Mail;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Site\Actions\ReserveOrder;
use App\Modules\Site\Models\SiteOrder;
use App\Support\I18n\Translate;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Reçu envoyé au client après le paiement en ligne, ou récapitulatif d'une réservation à payer
 * à l'accueil.
 */
final class OrderReceiptMail extends Mailable
{
    public function __construct(public readonly SiteOrder $order) {}

    public function envelope(): Envelope
    {
        $key = $this->order->isReservation() ? 'site::site.receipt.subject_reserved' : 'site::site.receipt.subject';

        return new Envelope(subject: Translate::text($key, [
            'brand' => app(Branding::class)->current()->name,
            'code' => $this->order->code,
        ]));
    }

    public function content(): Content
    {
        $branch = app(Branches::class)->directory();
        $card = collect($branch)->firstWhere('id', $this->order->branch_id);

        return new Content(markdown: 'site::mail.receipt', with: [
            'order' => $this->order,
            'branch' => $card,
            'brandName' => app(Branding::class)->current()->name,
            'amount' => $this->order->amount->isZero()
                ? Translate::text('site::site.order.free', [], $this->order->locale)
                : $this->order->amount->format($this->order->locale),
            'fee' => $this->feeText(),
            'total' => $this->order->total()->format($this->order->locale),
            'url' => route('site.order', $this->order),
            // Une réservation : à payer à l'accueil avant la fin du délai du club.
            'until' => $this->order->isReservation() ? app(ReserveOrder::class)->until($this->order, $this->order->locale) : '',
            'next' => $this->order->nextStep($card->name ?? '', $this->order->locale, $card?->timezone),
        ]);
    }

    /** « 5 000 F », ou « Offerts · Promo de Noël (au lieu de 5 000 F) » ; vide sans frais d'inscription. */
    private function feeText(): string
    {
        $fee = $this->order->registrationFee();
        $offered = $this->order->registrationFeeOffered();
        if ($fee === null) {
            return '';
        }

        return $offered !== null
            ? Translate::text('site::site.order.fee_offered', ['label' => (string) $this->order->registration_fee_label, 'price' => $offered->format($this->order->locale)], $this->order->locale)
            : $fee->format($this->order->locale);
    }
}
