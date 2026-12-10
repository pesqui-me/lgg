<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Le paiement de la commande est encaissé : on la marque payée et on envoie le reçu.
 * Sans effet si elle l'est déjà.
 */
final readonly class MarkOrderPaid
{
    public function handle(string $orderPublicId, string $paymentPublicId): ?SiteOrder
    {
        $order = DB::transaction(function () use ($orderPublicId, $paymentPublicId): ?SiteOrder {
            $order = SiteOrder::query()->where('public_id', $orderPublicId)->lockForUpdate()->first();
            if ($order === null || $order->isPaid()) {
                return null;
            }

            $order->fill(['paid_at' => CarbonImmutable::now(), 'payment_public_id' => $paymentPublicId])->save();

            return $order;
        });

        if ($order !== null) {
            Mail::to($order->customer_email, $order->customer_name)->locale($order->locale)->send(new OrderReceiptMail($order));
        }

        return $order;
    }
}
