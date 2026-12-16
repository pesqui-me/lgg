<?php

declare(strict_types=1);

namespace App\Modules\Sales\Jobs;

use App\Modules\Sales\Actions\EmailInvoice;
use App\Modules\Sales\Actions\NormalizeInvoice;
use App\Modules\Sales\Enums\NormalizationStatus;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\SaleInvoice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Normalise une facture par l'e-MECeF juste après son émission, puis l'envoie à la comptabilité.
 * Une coupure réseau est retentée deux fois ; un refus reste noté sur la facture (bouton « Réessayer »).
 */
final class NormalizeSaleInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Attentes avant de retenter une coupure réseau, en secondes. */
    public const array RETRY_AFTER = [60, 300];

    public function __construct(public readonly int $invoiceId, public readonly int $attempt = 0) {}

    public function handle(NormalizeInvoice $normalize, EmailInvoice $email): void
    {
        $invoice = SaleInvoice::query()->withoutGlobalScope('branch')->find($this->invoiceId);
        if ($invoice === null) {
            return;
        }
        try {
            $done = $normalize->handle($invoice);
        } catch (SaleRefused) {
            // L'e-MECeF a été coupé entre-temps : la facture part telle quelle.
            $email->handle($invoice);

            return;
        }
        if ($done->status === NormalizationStatus::Failed && $done->error_code === 'network' && isset(self::RETRY_AFTER[$this->attempt])) {
            self::dispatch($this->invoiceId, $this->attempt + 1)->delay(self::RETRY_AFTER[$this->attempt]);

            return;
        }
        if ($done->status !== NormalizationStatus::Failed) {
            $email->handle($invoice);
        }
    }
}
