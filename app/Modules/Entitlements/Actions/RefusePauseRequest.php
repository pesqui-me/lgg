<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Events\PauseRequestClosed;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * L'accueil refuse la pause demandée depuis le téléphone, en disant pourquoi : le client lit le
 * motif sur sa page « Mon abonnement ». Le motif reste sur la demande, pas dans l'historique.
 */
final readonly class RefusePauseRequest
{
    /**
     * @throws EntitlementRefused
     */
    public function handle(EntitlementPauseRequest $request, string $why, ?int $by = null): void
    {
        $why = trim($why);
        if (mb_strlen($why) < 3 || mb_strlen($why) > 300) {
            throw EntitlementRefused::because('pause_refusal_reason');
        }

        DB::transaction(function () use ($request, $why, $by): void {
            $locked = EntitlementPauseRequest::query()->withoutGlobalScope('branch')->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw EntitlementRefused::because('pause_request_closed');
            }
            $locked->forceFill([
                'decided_at' => CarbonImmutable::now(),
                'decided_by' => $by,
                'accepted' => false,
                'refusal' => $why,
            ])->save();
            EntitlementEvent::query()->create([
                'entitlement_id' => $locked->entitlement_id,
                'type' => 'pause_refused',
                'data' => ['from' => $locked->starts_on->toDateString(), 'to' => $locked->endsOn()->toDateString(), 'days' => $locked->days],
                'created_by' => $by,
            ]);
            $request->setRawAttributes($locked->getAttributes(), true);
        });
        PauseRequestClosed::dispatch($request->public_id);
    }
}
