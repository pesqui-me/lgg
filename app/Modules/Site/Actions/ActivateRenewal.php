<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;

/**
 * Un renouvellement payé depuis le lien de la carte s'ouvre seul, sur la fiche du client, le
 * lendemain de ce qui est déjà payé (ou aujourd'hui si plus rien ne court) : rien ne se perd et
 * l'accueil n'a rien à faire. Si ce n'est plus possible (fiche effacée, offre retirée), la commande
 * reste « payée, à activer » dans les ventes en ligne, comme une commande du site.
 */
final readonly class ActivateRenewal
{
    public function __construct(
        private Clients $clients,
        private Branches $branches,
        private ActivateOrder $activate,
    ) {}

    public function handle(SiteOrder $order): ?SiteOrder
    {
        if (! $order->renewal || ! $order->isPaid() || $order->entitlement_id !== null || $order->person_id === null) {
            return null;
        }
        $client = $this->clients->findById($order->person_id);
        if ($client === null) {
            return null;
        }
        $today = CarbonImmutable::now($this->branches->timezone($order->branch_id) ?? (string) config('app.timezone'))->toDateString();
        $next = app()->bound(OfferHolders::class) ? app(OfferHolders::class)->standing($client->id, $today)->nextStart($today) : null;

        try {
            return $this->activate->handle($order, $client->publicId, CarbonImmutable::parse($next ?? $today), null, grantAnyway: true);
        } catch (OrderRefused|EntitlementRefused|ClientRefused $e) {
            report($e);

            return null;
        }
    }
}
