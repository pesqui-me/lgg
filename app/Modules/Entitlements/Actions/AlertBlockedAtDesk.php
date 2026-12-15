<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Events\BlockedAtDesk;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Identity\Contracts\StaffDirectory;
use Illuminate\Support\Facades\Cache;

/**
 * « Prévenir le gérant » depuis le scan : un client bloqué attend à l'accueil. Une seule alerte par
 * client et par succursale en quelques minutes, même si l'accueil insiste.
 */
final readonly class AlertBlockedAtDesk
{
    /** Minutes pendant lesquelles une deuxième alerte pour le même client ne part pas. */
    public const int QUIET_MINUTES = 10;

    public function __construct(
        private Clients $clients,
        private StaffDirectory $staff,
    ) {}

    /** Vrai si l'alerte est partie maintenant. */
    public function handle(int $personId, int $branchId, ?int $by = null): bool
    {
        $block = AccessBlock::activeFor($personId);
        $client = $this->clients->findById($personId);
        if ($block === null || $client === null) {
            return false;
        }
        if (! Cache::add('entitlements.blocked_at_desk.'.$branchId.'.'.$personId, true, now()->addMinutes(self::QUIET_MINUTES))) {
            return false;
        }

        BlockedAtDesk::dispatch(
            $branchId,
            $client->name,
            $block->reason->label(),
            $by === null ? '' : ($this->staff->names([$by])[$by] ?? ''),
            route('clients.show', $client->publicId, false),
        );

        return true;
    }
}
