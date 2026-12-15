<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Recule la fin d'un abonnement de quelques jours (jours offerts) : l'historique de l'abonnement
 * le note, et les abonnements déjà payés « à la suite » reculent d'autant. Ne vérifie rien :
 * l'action qui l'appelle a déjà dit si c'était permis.
 */
final readonly class ExtendEntitlement
{
    public function __construct(private ShiftFollowing $shift) {}

    /**
     * @param  array<string, int|string>  $data  ce que l'historique garde en plus (motif…)
     * @return CarbonImmutable la nouvelle fin
     */
    public function handle(Entitlement $right, int $days, string $type, array $data = [], ?int $by = null): CarbonImmutable
    {
        return DB::transaction(function () use ($right, $days, $type, $data, $by): CarbonImmutable {
            /** @var Entitlement $locked */
            $locked = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->lockForUpdate()->findOrFail($right->id);
            $oldEnd = $locked->endsOn();
            $base = $locked->base_ends_on;
            if ($oldEnd === null || $base === null) {
                // Sans date de fin, il n'y a rien à reculer.
                return $right->starts_on;
            }
            $locked->base_ends_on = $base->addDays($days);
            $locked->save();
            EntitlementEvent::query()->create([
                'entitlement_id' => $locked->id,
                'type' => $type,
                'data' => ['days' => $days, 'from' => $oldEnd->toDateString(), 'to' => $oldEnd->addDays($days)->toDateString()] + $data,
                'created_by' => $by,
            ]);
            $this->shift->handle($locked, $oldEnd, $by);
            $right->refresh();

            return $oldEnd->addDays($days);
        });
    }
}
