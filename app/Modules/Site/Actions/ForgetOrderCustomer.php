<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Payments\Contracts\Payments;
use App\Modules\Site\Models\SiteOrder;

/**
 * Efface le nom, l'e-mail et le téléphone saisis sur les commandes en ligne d'un client qui a
 * demandé l'effacement de ses données, et sur leurs demandes de paiement. L'offre, le montant et la
 * date restent : c'est une vente.
 */
final readonly class ForgetOrderCustomer
{
    public function __construct(private Payments $payments) {}

    public function handle(int $personId): void
    {
        $orders = SiteOrder::query()->withoutGlobalScope('branch')->where('person_id', $personId)->get();
        foreach ($orders as $order) {
            $order->forceFill(['customer_name' => '', 'customer_email' => '', 'customer_phone' => ''])->save();
            if ($order->payment_public_id !== null) {
                $this->payments->forgetCustomer($order->payment_public_id);
            }
        }
    }
}
