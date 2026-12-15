<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\RenewalResponse;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Note ce qu'un client relancé a répondu. La réponse remplace celle d'avant (gardée, mais retirée)
 * et décide du jour où le client revient dans « Finit bientôt » s'il n'a toujours pas renouvelé :
 * le lendemain pour « aujourd'hui », lundi pour « cette semaine », 3 jours pour « en ligne », le
 * jour choisi pour « à rappeler », jamais pour « ne renouvelle pas ».
 */
final readonly class RecordRenewalAnswer
{
    /** « À rappeler » : au plus tard dans un mois. */
    public const int CALL_BACK_MAX_DAYS = 30;

    /** « En ligne » : le temps de payer depuis le téléphone. */
    public const int ONLINE_DAYS = 3;

    public function __construct(private BranchToday $today) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(Entitlement $entitlement, RenewalAnswer $answer, ?string $detail = null, ?CarbonImmutable $callOn = null, ?int $by = null): RenewalResponse
    {
        if ($entitlement->cancelled_at !== null || $entitlement->kind === OfferKind::Single) {
            throw EntitlementRefused::because('answer_not_allowed');
        }
        if ($answer === RenewalAnswer::CallBack ? $detail !== null : ! in_array($detail, $answer->details(), true)) {
            throw EntitlementRefused::because('answer_detail');
        }

        $today = $this->today->handle($entitlement->branch_id);
        $followUp = match ($answer) {
            RenewalAnswer::CallBack => $this->callDay($callOn, $today),
            RenewalAnswer::WillRenew => match ($detail) {
                'today' => $today->addDay(),
                'online' => $today->addDays(self::ONLINE_DAYS),
                default => $today->next(CarbonInterface::MONDAY),
            },
            RenewalAnswer::NotRenewing => null,
        };

        return DB::transaction(function () use ($entitlement, $answer, $detail, $followUp, $by): RenewalResponse {
            RenewalResponse::query()->withoutGlobalScope('branch')->active()
                ->where('entitlement_id', $entitlement->id)
                ->lockForUpdate()
                ->update(['cleared_at' => now(), 'cleared_by' => $by]);

            return RenewalResponse::query()->withoutGlobalScope('branch')->create([
                'entitlement_id' => $entitlement->id,
                'person_id' => $entitlement->person_id,
                'branch_id' => $entitlement->branch_id,
                'answer' => $answer,
                'detail' => $detail,
                'follow_up_on' => $followUp,
                'created_by' => $by,
            ]);
        });
    }

    /**
     * @throws EntitlementRefused
     */
    private function callDay(?CarbonImmutable $day, CarbonImmutable $today): CarbonImmutable
    {
        if ($day === null || $day->lte($today) || $day->gt($today->addDays(self::CALL_BACK_MAX_DAYS))) {
            throw EntitlementRefused::because('answer_call_day', ['days' => self::CALL_BACK_MAX_DAYS]);
        }

        return CarbonImmutable::parse($day->toDateString(), (string) config('app.timezone'));
    }
}
