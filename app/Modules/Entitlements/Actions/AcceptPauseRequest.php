<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Events\PauseRequestClosed;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * L'accueil accepte la pause demandée depuis le téléphone : la pause est posée avec les mêmes
 * règles qu'à l'accueil. Si la réponse arrive après le jour demandé, la pause part d'aujourd'hui,
 * pour le même nombre de jours.
 */
final readonly class AcceptPauseRequest
{
    public function __construct(
        private PauseEntitlement $pause,
        private BranchToday $today,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(EntitlementPauseRequest $request, ?int $by = null): EntitlementPause
    {
        $pause = DB::transaction(function () use ($request, $by): EntitlementPause {
            $locked = EntitlementPauseRequest::query()->withoutGlobalScope('branch')->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw EntitlementRefused::because('pause_request_closed');
            }
            $entitlement = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->findOrFail($locked->entitlement_id);
            $today = $this->today->handle($entitlement->branch_id);
            $start = $locked->starts_on->lt($today) ? $today : $locked->starts_on;
            $pause = $this->pause->handle($entitlement, $start, $locked->days, null, $by, $locked->reason_code);

            $locked->forceFill([
                'decided_at' => CarbonImmutable::now(),
                'decided_by' => $by,
                'accepted' => true,
                'pause_id' => $pause->id,
            ])->save();
            $request->setRawAttributes($locked->getAttributes(), true);

            return $pause;
        });
        PauseRequestClosed::dispatch($request->public_id);

        return $pause;
    }
}
