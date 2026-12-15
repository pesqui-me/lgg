<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Site\Actions\PlaceRenewal;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Offers\OnlineRenewals;
use App\Support\Offers\RenewalRefused;
use App\Support\Offers\RenewalRequest;
use App\Support\Offers\RenewalState;

/**
 * Le renouvellement en ligne vu des droits d'accès : une commande du site, payée en ligne, qui
 * s'active seule (PlaceRenewal, puis MarkOrderPaid).
 */
final readonly class SiteRenewals implements OnlineRenewals
{
    public function __construct(
        private Payments $payments,
        private Settings $settings,
        private PlaceRenewal $place,
    ) {}

    public function available(int $branchId): bool
    {
        return $this->payments->isAvailable((string) $this->settings->get('organization.currency', $branchId));
    }

    public function start(RenewalRequest $request): string
    {
        try {
            return $this->place->handle($request)[1];
        } catch (OrderRefused $e) {
            throw new RenewalRefused($e->getMessage(), previous: $e);
        }
    }

    public function state(string $orderPublicId, int $personId): ?RenewalState
    {
        // Sans succursale choisie (page publique de la carte), aucune commande n'est cachée.
        $order = SiteOrder::query()
            ->where('public_id', $orderPublicId)
            ->where('renewal', true)
            ->where('person_id', $personId)
            ->first();
        if ($order === null) {
            return null;
        }

        return new RenewalState(
            $order->isPaid(),
            $order->offer_name,
            $order->amount,
            $order->starts_on?->toDateString(),
            ! $order->isPaid() && $order->payment_public_id !== null ? $this->payments->checkoutUrl($order->payment_public_id) : null,
            $order->customer_email,
        );
    }
}
