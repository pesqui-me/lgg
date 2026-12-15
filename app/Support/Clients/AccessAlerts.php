<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Prévenir le gérant depuis l'accueil : un client dont l'accès est bloqué vient de se présenter.
 * Fourni par le module Abonnements ; sans lui, le bouton n'apparaît pas.
 */
interface AccessAlerts
{
    /** Rien ne part si le client n'est plus bloqué, ni deux fois en quelques minutes. */
    public function blockedAtDesk(int $personId, int $branchId, ?int $by): void;
}
