<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\AlertGrid;
use App\Support\Notifications\RuleSwitches;

/**
 * Une case de « Qui est prévenu » (Réglages › Caisse) : un rôle de l'équipe prévenu ou non d'un
 * événement de caisse, dans une ou plusieurs salles (« Toutes les salles » les règle toutes).
 */
final readonly class SwitchCashAlert
{
    public function __construct(private RuleSwitches $switches) {}

    /**
     * @param  list<int>  $branchIds
     *
     * @throws SaleRefused
     */
    public function handle(array $branchIds, string $row, string $who, bool $on, ?int $by = null): void
    {
        $code = AlertGrid::ruleCode($row);
        if ($code === null || ! in_array($who, AlertGrid::WHO, true)) {
            throw SaleRefused::because('alert_cell');
        }
        foreach (array_unique($branchIds) as $branchId) {
            foreach (AlertGrid::roles($who) as $role) {
                $this->switches->set($code, $branchId, $role, $on, $by);
            }
        }
    }
}
