<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Le paiement de la commande est encaissé (ou rien n'est dû : découverte offerte) : on la marque
 * payée et on envoie le reçu (s'il y a une adresse).
 * Sans effet si elle l'est déjà. Une commande payée au prix d'une promotion y prend sa place,
 * même si la limite vient d'être atteinte : le client a déjà payé. Un renouvellement depuis le lien
 * de la carte s'ouvre aussitôt, à la suite de ce qui est déjà payé.
 */
final readonly class MarkOrderPaid
{
    public function __construct(private Offers $offers, private ActivateRenewal $renewal) {}

    public function handle(string $orderPublicId, ?string $paymentPublicId): ?SiteOrder
    {
        $order = DB::transaction(function () use ($orderPublicId, $paymentPublicId): ?SiteOrder {
            $order = SiteOrder::query()->where('public_id', $orderPublicId)->lockForUpdate()->first();
            if ($order === null || $order->isPaid()) {
                return null;
            }

            $order->fill(['paid_at' => CarbonImmutable::now(), 'payment_public_id' => $paymentPublicId])->save();
            $promotion = $order->promotionPublicId();
            if ($promotion !== null) {
                $this->offers->claimPromotion($promotion, $order->branch_id, $order->person_id, 'order', $order->public_id, force: true);
            }

            return $order;
        });

        if ($order === null) {
            return null;
        }
        if ($order->renewal) {
            $order = $this->renewal->handle($order) ?? $order;
        }
        if ($order->customer_email !== '') {
            Mail::to($order->customer_email, $order->customer_name)->locale($order->locale)->send(new OrderReceiptMail($order));
        }

        return $order;
    }
}
