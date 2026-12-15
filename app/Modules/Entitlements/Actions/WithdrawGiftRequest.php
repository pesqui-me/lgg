<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Events\GiftRequestClosed;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementGift;
use Illuminate\Support\Facades\DB;

/**
 * Le gérant retire sa demande de jours offerts tant que la direction n'a pas répondu (le client
 * est revenu, erreur de saisie) : elle disparaît de « à traiter ».
 */
final readonly class WithdrawGiftRequest
{
    /**
     * @throws EntitlementRefused
     */
    public function handle(EntitlementGift $request, ?int $by = null): void
    {
        DB::transaction(function () use ($request, $by): void {
            /** @var EntitlementGift $locked */
            $locked = EntitlementGift::query()->withoutGlobalScope('branch')->lockForUpdate()->findOrFail($request->id);
            if (! $locked->isPending()) {
                throw EntitlementRefused::because('gift_request_closed');
            }
            $request->withdrawn_at = now()->toImmutable();
            $request->save();
            EntitlementEvent::query()->create([
                'entitlement_id' => $request->entitlement_id,
                'type' => 'gift_withdrawn',
                'data' => ['days' => $request->days],
                'created_by' => $by,
            ]);
        });

        GiftRequestClosed::dispatch($request->public_id);
    }
}
