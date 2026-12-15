<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Journal;

use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ErasureCheck;
use App\Support\I18n\Translate;

/**
 * Avant d'effacer un client : pas d'abonnement en cours, en pause ou à venir (dans aucune
 * succursale). On l'arrête ou on le rembourse d'abord.
 */
final readonly class EntitlementErasureCheck implements ErasureCheck
{
    public function __construct(private ClientAccess $access) {}

    public function blockers(int $personId): array
    {
        $check = $this->access->for([$personId], null)[$personId] ?? null;
        if ($check === null || in_array($check->rights(), [AccessVerdict::None, AccessVerdict::Expired], true)) {
            return [];
        }

        return [Translate::text('entitlements::entitlements.erase.running', ['offer' => (string) $check->offerName])];
    }
}
