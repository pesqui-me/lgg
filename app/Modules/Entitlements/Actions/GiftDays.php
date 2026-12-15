<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\GiftReason;
use App\Modules\Entitlements\Events\DaysGifted;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Queries\GiftAllowance;
use App\Modules\Identity\Contracts\StaffDirectory;
use Illuminate\Support\Facades\DB;

/**
 * « Offrir des jours » : la fin d'un abonnement (en cours, en pause ou déjà payé) recule de
 * quelques jours, avec un motif, sans rien encaisser. Le gérant offre seul jusqu'à la limite du
 * mois fixée par la direction (par client, tous abonnements compris) ; au-delà, il demande à la
 * direction (RequestGiftDays). La direction offre sans limite. Les abonnements déjà payés « à la
 * suite » reculent d'autant. Quand c'est le gérant qui offre, la direction est prévenue.
 */
final readonly class GiftDays
{
    /** Au plus, en une fois, même pour la direction. */
    public const int MAX_DAYS = 90;

    public function __construct(
        private ExtendEntitlement $extend,
        private GiftAllowance $allowance,
        private BranchToday $today,
        private Clients $clients,
        private StaffDirectory $staff,
    ) {}

    /**
     * @param  bool  $unlimited  la direction : pas de limite du mois
     *
     * @throws EntitlementRefused
     */
    public function handle(Entitlement $right, int $days, GiftReason $reason, ?string $detail = null, ?int $by = null, bool $unlimited = false): EntitlementGift
    {
        $refused = $this->refusal($right, $days, $reason, $detail, $unlimited);
        if ($refused !== null) {
            throw $refused;
        }
        $detail = self::clean($detail);

        $gift = DB::transaction(function () use ($right, $days, $reason, $detail, $by, $unlimited): EntitlementGift {
            // Deux clics au même instant : on relit la limite une fois l'abonnement verrouillé.
            Entitlement::query()->withoutGlobalScope('branch')->whereKey($right->id)->lockForUpdate()->first();
            if (! $unlimited && $this->overLimit($right, $days) !== null) {
                throw $this->overLimit($right, $days);
            }
            $gift = EntitlementGift::query()->create([
                'entitlement_id' => $right->id,
                'person_id' => $right->person_id,
                'branch_id' => $right->branch_id,
                'days' => $days,
                'reason' => $reason,
                'detail' => $detail,
            ]);
            $gift->granted_on = $this->today->handle($right->branch_id);
            $gift->decided_at = now()->toImmutable();
            $gift->decided_by = $by;
            $gift->save();
            // La précision libre reste sur la ligne (effacée avec le client), pas dans l'historique.
            $this->extend->handle($right, $days, 'gifted', ['reason' => $reason->value], $by);

            return $gift;
        });

        if (! $unlimited) {
            $client = $this->clients->findById($right->person_id);
            DaysGifted::dispatch(
                $right->branch_id,
                $client->name ?? '',
                $right->offer_name,
                $days,
                $reason->label(),
                $by === null ? '' : ($this->staff->names([$by])[$by] ?? ''),
                $client === null ? '' : route('clients.show', $client->publicId, false),
            );
        }

        return $gift;
    }

    /**
     * Pourquoi ces jours ne peuvent pas être offerts, sans rien enregistrer ; null s'ils le peuvent.
     */
    public function refusal(Entitlement $right, int $days, GiftReason $reason, ?string $detail = null, bool $unlimited = false): ?EntitlementRefused
    {
        $refused = $this->rightRefusal($right, $days);
        if ($refused !== null) {
            return $refused;
        }
        if ($reason === GiftReason::Other && mb_strlen((string) self::clean($detail)) < 3) {
            return EntitlementRefused::because('gift_detail');
        }

        return $unlimited ? null : $this->overLimit($right, $days);
    }

    /**
     * Ce qui empêche de reculer la fin de cet abonnement de tant de jours, motif mis à part : un
     * abonnement avec une fin, ni annulé ni fini, et une durée raisonnable.
     */
    public function rightRefusal(Entitlement $right, int $days): ?EntitlementRefused
    {
        if ($right->kind !== OfferKind::Membership || $right->base_ends_on === null || $right->cancelled_at !== null) {
            return EntitlementRefused::because('gift_not_allowed');
        }
        $right->loadMissing('pauses');
        if ($right->statusOn($this->today->handle($right->branch_id)) === EntitlementStatus::Expired) {
            return EntitlementRefused::because('gift_expired');
        }
        if ($days < 1 || $days > self::MAX_DAYS) {
            return EntitlementRefused::because('gift_days', ['max' => self::MAX_DAYS]);
        }

        return null;
    }

    private function overLimit(Entitlement $right, int $days): ?EntitlementRefused
    {
        $room = $this->allowance->for($right);
        if ($room['max'] >= $room['given'] + $days) {
            return null;
        }

        return EntitlementRefused::because('gift_over_limit', ['max' => $room['max'], 'given' => $room['given']]);
    }

    public static function clean(?string $detail): ?string
    {
        $detail = trim((string) $detail);

        return $detail === '' ? null : mb_substr($detail, 0, 255);
    }
}
