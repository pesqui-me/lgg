<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Events\GiftRequestAnswered;
use App\Modules\Entitlements\Events\GiftRequestClosed;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementGift;
use Illuminate\Support\Facades\DB;

/**
 * La direction refuse les jours demandés par le gérant, avec ou sans un mot d'explication pour
 * lui : rien ne bouge, et il est prévenu.
 */
final readonly class RefuseGiftRequest
{
    public function __construct(private Clients $clients) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(EntitlementGift $request, ?string $why = null, ?int $by = null): EntitlementGift
    {
        $why = trim((string) $why);
        if (mb_strlen($why) > 300) {
            throw EntitlementRefused::because('gift_refusal_long');
        }
        DB::transaction(function () use ($request, $why, $by): void {
            /** @var EntitlementGift $locked */
            $locked = EntitlementGift::query()->withoutGlobalScope('branch')->lockForUpdate()->findOrFail($request->id);
            if (! $locked->isPending()) {
                throw EntitlementRefused::because('gift_request_closed');
            }
            $request->decided_at = now()->toImmutable();
            $request->decided_by = $by;
            $request->refusal = $why === '' ? null : $why;
            $request->save();
            EntitlementEvent::query()->create([
                'entitlement_id' => $request->entitlement_id,
                'type' => 'gift_refused',
                'data' => ['days' => $request->days],
                'created_by' => $by,
            ]);
        });

        GiftRequestClosed::dispatch($request->public_id);
        if ($request->requested_by !== null) {
            $client = $this->clients->findById($request->person_id);
            GiftRequestAnswered::dispatch(
                false,
                $request->branch_id,
                $request->requested_by,
                $client->name ?? '',
                $request->entitlement->offer_name,
                $request->days,
                $client === null ? '' : route('clients.show', $client->publicId, false),
            );
        }

        return $request;
    }
}
