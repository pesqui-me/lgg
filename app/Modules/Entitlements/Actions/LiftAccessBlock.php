<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\AccessBlock;
use Illuminate\Support\Facades\DB;

/**
 * « Débloquer l'accès » : le client entre de nouveau dès le prochain scan. Le blocage reste dans
 * le journal du client.
 */
final readonly class LiftAccessBlock
{
    /**
     * @throws EntitlementRefused
     */
    public function handle(AccessBlock $block, ?int $by = null): AccessBlock
    {
        return DB::transaction(function () use ($block, $by): AccessBlock {
            $fresh = AccessBlock::query()->withoutGlobalScope('branch')->whereKey($block->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isActive()) {
                throw EntitlementRefused::because('block_lifted');
            }
            $fresh->lifted_at = now()->toImmutable();
            $fresh->lifted_by = $by;
            $fresh->save();

            return $fresh;
        });
    }
}
