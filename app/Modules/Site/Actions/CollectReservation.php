<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;

/**
 * Le client d'une réservation est à l'accueil : on le rattache à sa fiche (trouvée ou créée à
 * partir de la réservation), puis la caisse s'ouvre avec lui et l'offre réservée. Quand la vente
 * ouvre son droit d'accès, la réservation est reçue.
 */
final readonly class CollectReservation
{
    public function __construct(private Clients $clients) {}

    /**
     * @param  string|null  $clientRef  code ou identifiant public d'une fiche existante ; null = créer la fiche
     *
     * @throws OrderRefused
     * @throws ClientRefused
     */
    public function handle(SiteOrder $order, ?string $clientRef, ?int $by = null): ClientCard
    {
        if (! $order->isReservation() || $order->handled_at !== null) {
            throw OrderRefused::because('not_reserved');
        }
        $client = $clientRef !== null ? $this->clients->find($clientRef) : $this->clients->register($order->clientInput(), $by);
        if ($client === null) {
            throw OrderRefused::because('unknown_client');
        }
        $order->person_id = $client->id;
        $order->save();

        return $client;
    }
}
