<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Enums\BlockReason;
use App\Modules\Entitlements\Events\AccessBlocked;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Identity\Contracts\StaffDirectory;
use Illuminate\Support\Facades\DB;

/**
 * « Bloquer l'accès » : plus aucune entrée pour ce client, dans aucune succursale, jusqu'à
 * « Débloquer ». Ses abonnements ne bougent pas : les jours continuent de compter. Le scan
 * affiche le motif à l'accueil ; la direction est prévenue.
 */
final readonly class BlockAccess
{
    public function __construct(
        private Clients $clients,
        private StaffDirectory $staff,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(int $personId, int $branchId, BlockReason $reason, ?int $by = null): AccessBlock
    {
        $client = $this->clients->findById($personId);
        if ($client === null) {
            throw EntitlementRefused::because('block_no_client');
        }

        $block = DB::transaction(function () use ($personId, $branchId, $reason, $by): AccessBlock {
            // Deux clics au même instant : un seul blocage en cours par client.
            $current = AccessBlock::query()->withoutGlobalScope('branch')
                ->where('person_id', $personId)->whereNull('lifted_at')->lockForUpdate()->first();
            if ($current !== null) {
                throw EntitlementRefused::because('block_already');
            }

            return AccessBlock::query()->create([
                'person_id' => $personId,
                'branch_id' => $branchId,
                'reason' => $reason,
                'blocked_by' => $by,
            ]);
        });

        AccessBlocked::dispatch(
            $branchId,
            $client->name,
            $reason->label(),
            $by === null ? '' : ($this->staff->names([$by])[$by] ?? ''),
            route('clients.show', $client->publicId, false),
        );

        return $block;
    }
}
