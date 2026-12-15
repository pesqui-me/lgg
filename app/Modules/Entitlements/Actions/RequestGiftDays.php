<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Enums\GiftReason;
use App\Modules\Entitlements\Events\GiftRequested;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Identity\Contracts\StaffDirectory;
use Illuminate\Support\Facades\DB;

/**
 * Au-delà de sa limite du mois, le gérant demande à la direction d'offrir les jours : rien ne
 * bouge tant qu'elle n'a pas accordé. Une seule demande en attente par client ; la direction a
 * un élément « à traiter » qui mène à la fiche.
 */
final readonly class RequestGiftDays
{
    public function __construct(
        private GiftDays $gift,
        private Clients $clients,
        private StaffDirectory $staff,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(Entitlement $right, int $days, GiftReason $reason, ?string $detail, int $by): EntitlementGift
    {
        $refused = $this->gift->refusal($right, $days, $reason, $detail, unlimited: true);
        if ($refused !== null) {
            throw $refused;
        }

        $request = DB::transaction(function () use ($right, $days, $reason, $detail, $by): EntitlementGift {
            Entitlement::query()->withoutGlobalScope('branch')->whereKey($right->id)->lockForUpdate()->first();
            if (EntitlementGift::query()->withoutGlobalScope('branch')->pending()->where('person_id', $right->person_id)->exists()) {
                throw EntitlementRefused::because('gift_request_pending');
            }
            $request = EntitlementGift::query()->create([
                'entitlement_id' => $right->id,
                'person_id' => $right->person_id,
                'branch_id' => $right->branch_id,
                'days' => $days,
                'reason' => $reason,
                'detail' => GiftDays::clean($detail),
                'requested_by' => $by,
            ]);
            EntitlementEvent::query()->create([
                'entitlement_id' => $right->id,
                'type' => 'gift_requested',
                'data' => ['days' => $days, 'reason' => $reason->value],
                'created_by' => $by,
            ]);

            return $request;
        });

        $client = $this->clients->findById($right->person_id);
        GiftRequested::dispatch(
            $request->public_id,
            $right->branch_id,
            $client->name ?? '',
            $right->offer_name,
            $days,
            $reason->label(),
            $this->staff->names([$by])[$by] ?? '',
            $client === null ? '' : route('clients.show', $client->publicId, false).'#jours-offerts',
        );

        return $request;
    }
}
