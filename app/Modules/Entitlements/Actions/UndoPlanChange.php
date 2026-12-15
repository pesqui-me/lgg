<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use Illuminate\Support\Facades\DB;

/**
 * La vente d'un changement de formule est remboursée : l'ancien abonnement retrouve les jours
 * que le changement lui avait retirés. Sans effet si rien n'a été retiré par cette vente, ou si
 * c'est déjà rendu.
 */
final readonly class UndoPlanChange
{
    public function __construct(private ExtendEntitlement $extend) {}

    public function handle(int $entitlementId, string $saleRef, ?int $by = null): void
    {
        DB::transaction(function () use ($entitlementId, $saleRef, $by): void {
            $right = Entitlement::query()->withoutGlobalScope('branch')->lockForUpdate()->find($entitlementId);
            if ($right === null || $right->cancelled_at !== null) {
                return;
            }
            $events = EntitlementEvent::query()
                ->where('entitlement_id', $right->id)
                ->whereIn('type', ['plan_changed', 'plan_change_undone'])
                ->get()
                ->filter(fn (EntitlementEvent $e): bool => ($e->data['sale'] ?? null) === $saleRef);
            $changed = $events->firstWhere('type', 'plan_changed');
            if ($changed === null || $events->contains('type', 'plan_change_undone')) {
                return;
            }
            $days = abs((int) ($changed->data['days'] ?? 0));
            if ($days === 0) {
                return;
            }
            $this->extend->handle($right, $days, 'plan_change_undone', ['sale' => $saleRef], $by);
        });
    }
}
