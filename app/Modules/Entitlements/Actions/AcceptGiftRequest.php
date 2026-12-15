<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Events\GiftRequestAnswered;
use App\Modules\Entitlements\Events\GiftRequestClosed;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementGift;
use Illuminate\Support\Facades\DB;

/**
 * La direction accorde les jours demandés par le gérant : la fin de l'abonnement recule (et les
 * abonnements déjà payés « à la suite » avec elle) ; le gérant qui a demandé est prévenu.
 */
final readonly class AcceptGiftRequest
{
    public function __construct(
        private GiftDays $gift,
        private ExtendEntitlement $extend,
        private BranchToday $today,
        private Clients $clients,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(EntitlementGift $request, ?int $by = null): EntitlementGift
    {
        $right = $request->entitlement;
        $refused = $this->gift->rightRefusal($right, $request->days);
        if ($refused !== null) {
            throw $refused;
        }

        DB::transaction(function () use ($request, $right, $by): void {
            /** @var EntitlementGift $locked */
            $locked = EntitlementGift::query()->withoutGlobalScope('branch')->lockForUpdate()->findOrFail($request->id);
            if (! $locked->isPending()) {
                throw EntitlementRefused::because('gift_request_closed');
            }
            $request->granted_on = $this->today->handle($right->branch_id);
            $request->decided_at = now()->toImmutable();
            $request->decided_by = $by;
            $request->save();
            $this->extend->handle($right, $request->days, 'gifted', ['reason' => $request->reason->value, 'requested' => 1], $by);
        });

        GiftRequestClosed::dispatch($request->public_id);
        $this->answered($request, true);

        return $request;
    }

    private function answered(EntitlementGift $request, bool $accepted): void
    {
        if ($request->requested_by === null) {
            return;
        }
        $client = $this->clients->findById($request->person_id);
        GiftRequestAnswered::dispatch(
            $accepted,
            $request->branch_id,
            $request->requested_by,
            $client->name ?? '',
            $request->entitlement->offer_name,
            $request->days,
            $client === null ? '' : route('clients.show', $client->publicId, false),
        );
    }
}
