<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Money\Money;
use App\Support\Offers\OfferHolders;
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
        private Offers $offers,
    ) {}

    /**
     * @param  string|null  $clientRef  code ou identifiant public d'une fiche existante ; null = créer la fiche
     * @param  bool  $grantAnyway  l'accueil accorde quand même une promotion « nouveaux clients » à un ancien client
     *
     * @throws OrderRefused
     * @throws EntitlementRefused
     * @throws ClientRefused
     */
    public function handle(SiteOrder $order, ?string $clientRef, CarbonImmutable $startsOn, ?int $by = null, bool $grantAnyway = false): SiteOrder
    {
        if (! $order->isPaid()) {
            throw OrderRefused::because('not_paid');
        }
        if ($order->entitlement_id !== null) {
            throw OrderRefused::because('already_activated');
        }

        return DB::transaction(function () use ($order, $clientRef, $startsOn, $by, $grantAnyway): SiteOrder {
            $client = $clientRef !== null ? $this->clients->find($clientRef) : $this->clients->register($this->fromOrder($order), $by);
            if ($client === null) {
                throw OrderRefused::because('unknown_client');
            }
            if ($clientRef !== null && ! $grantAnyway) {
                $this->checkNewClientPromotion($order, $client->id);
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
                'starts_on' => $startsOn->toDateString(),
                'handled_at' => $order->handled_at ?? CarbonImmutable::now(),
                'handled_by' => $order->handled_by ?? $by,
            ])->save();

            return $order;
        });
    }

    /**
     * Une promotion « nouveaux clients » prise en ligne par quelqu'un qui a déjà eu un abonnement ou
     * un carnet : l'accueil le voit, avec l'écart, et décide (encaisser l'écart, ou accorder).
     *
     * @throws OrderRefused
     */
    private function checkNewClientPromotion(SiteOrder $order, int $personId): void
    {
        $rule = (string) $order->price_rule;
        if (! str_starts_with($rule, 'promo:') || ! app()->bound(OfferHolders::class)) {
            return;
        }
        if (! $this->offers->isForNewClients(substr($rule, strlen('promo:')))) {
            return;
        }
        if (app(OfferHolders::class)->standing($personId, CarbonImmutable::now()->toDateString())->isNew) {
            return;
        }
        $gap = Money::of(max(0, (int) $order->list_price_minor - $order->amount->amountMinor), $order->amount->currency->code);

        throw OrderRefused::because('promo_former_client', ['label' => (string) $order->price_label, 'gap' => $gap->format(app()->getLocale())]);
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
