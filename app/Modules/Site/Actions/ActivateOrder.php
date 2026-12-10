<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Le client d'une commande en ligne payée se présente : on la rattache à sa fiche (existante
 * ou créée à partir de la commande) et on ouvre son droit d'accès. Une seule fois.
 */
final readonly class ActivateOrder
{
    public function __construct(
        private Clients $clients,
        private Entitlements $entitlements,
    ) {}

    /**
     * @param  string|null  $clientRef  code ou identifiant public d'une fiche existante ; null = créer la fiche
     *
     * @throws OrderRefused
     */
    public function handle(SiteOrder $order, ?string $clientRef, CarbonImmutable $startsOn, ?int $by = null): SiteOrder
    {
        if (! $order->isPaid()) {
            throw OrderRefused::because('not_paid');
        }
        if ($order->entitlement_id !== null) {
            throw OrderRefused::because('already_activated');
        }

        return DB::transaction(function () use ($order, $clientRef, $startsOn, $by): SiteOrder {
            $client = $clientRef !== null ? $this->clients->find($clientRef) : $this->clients->register($this->fromOrder($order), $by);
            if ($client === null) {
                throw OrderRefused::because('unknown_client');
            }

            $entitlementId = $this->entitlements->grant(new GrantInput(
                $client->id,
                $order->offer_public_id,
                $order->branch_id,
                $startsOn,
                EntitlementSource::Online,
                $order->code,
            ), $by);

            $order->fill([
                'person_id' => $client->id,
                'entitlement_id' => $entitlementId,
                'handled_at' => $order->handled_at ?? CarbonImmutable::now(),
                'handled_by' => $order->handled_by ?? $by,
            ])->save();

            return $order;
        });
    }

    /** Le nom saisi sur le site est en un seul champ : premier mot = prénom, le reste = nom. */
    private function fromOrder(SiteOrder $order): ClientInput
    {
        $parts = preg_split('/\s+/u', trim($order->customer_name)) ?: [];
        $first = (string) array_shift($parts);
        $last = $parts !== [] ? implode(' ', $parts) : $first;

        return new ClientInput($first, $last, $order->customer_phone, $order->customer_email, homeBranchId: $order->branch_id);
    }
}
