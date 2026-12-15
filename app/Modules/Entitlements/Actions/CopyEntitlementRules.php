<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\ReminderGrid;

/**
 * Recopie les règles des abonnements d'une succursale vers d'autres (un clic pour que tous les
 * clubs fassent pareil).
 */
final readonly class CopyEntitlementRules
{
    public function __construct(
        private BranchRules $rules,
        private UpdateEntitlementRules $update,
        private ReminderGrid $grid,
        private SwitchReminder $switch,
    ) {}

    /**
     * @param  list<int>  $toBranchIds
     *
     * @throws EntitlementRefused
     */
    public function handle(int $fromBranchId, array $toBranchIds, ?int $by = null): void
    {
        $pause = $this->rules->pause($fromBranchId);
        $presale = $this->rules->presaleDays($fromBranchId);
        $renewOnline = $this->rules->renewOnline($fromBranchId);
        $giftMax = $this->rules->giftMax($fromBranchId);
        foreach (array_unique($toBranchIds) as $branchId) {
            if ($branchId !== $fromBranchId) {
                $this->update->handle($branchId, $pause, $presale, $by, $renewOnline, $giftMax);
                $this->copyGrid($fromBranchId, $branchId, $by);
            }
        }
    }

    /**
     * « Qui est prévenu, et quand » : seules les cases différentes sont réécrites.
     *
     * @throws EntitlementRefused
     */
    private function copyGrid(int $fromBranchId, int $toBranchId, ?int $by): void
    {
        foreach (ReminderGrid::rows() as $row) {
            $target = $this->grid->state($row, $toBranchId);
            foreach ($this->grid->state($row, $fromBranchId) as $who => $on) {
                if ($on !== null && $target[$who] !== $on) {
                    $this->switch->handle($toBranchId, $row, $who, $on, $by);
                }
            }
        }
    }
}
