<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Support\Notifications\RuleSwitches;

/**
 * La carte « Qui est prévenu » de Réglages › Caisse : les 13 événements de caisse (journée de
 * caisse, ventes, ardoise, stock) et les rôles de l'équipe prévenus dans NOGYM, salle par salle.
 * Chaque case allume ou coupe un rôle dans la règle de notification de l'événement ; le reste des
 * règles (canaux, délais, conditions) reste dans Notifications › Règles.
 */
final readonly class AlertGrid
{
    /** Colonnes : les rôles prévenus. */
    public const array WHO = ['reception', 'manager', 'director'];

    /** La colonne « Direction » : le propriétaire et les directeurs, ensemble. */
    public const array DIRECTION = ['owner', 'director'];

    /**
     * Les lignes par groupe, chacune avec la règle de notification qu'elle allume ou coupe.
     *
     * @var array<string, array<string, string>>
     */
    public const array GROUPS = [
        'drawer' => [
            'cash_float_differs' => 'sales.cash_float_differs.manager',
            'cash_gap' => 'sales.cash_gap.manager',
            'cash_gap_large' => 'sales.cash_gap_large.direction',
            'cash_left_open' => 'sales.cash_left_open.manager',
            'cash_out_large' => 'sales.cash_out_large.direction',
        ],
        'sales' => [
            'sale_cancelled' => 'sales.sale_cancelled.manager',
            'sale_refunded' => 'sales.sale_refunded.direction',
            'discount_granted' => 'sales.discount_granted.direction',
            'credit_note_issued' => 'sales.credit_note_issued.direction',
        ],
        'tab' => [
            'tab_limit_reached' => 'sales.tab_limit_reached.manager',
            'tab_reminded' => 'sales.tab_reminded.manager',
        ],
        'stock' => [
            'stock_low' => 'inventory.stock_low.manager',
            'stock_negative' => 'inventory.stock_negative.manager',
        ],
    ];

    public function __construct(private RuleSwitches $switches) {}

    /**
     * Toutes les lignes, dans l'ordre de la carte.
     *
     * @return list<string>
     */
    public static function rows(): array
    {
        return array_merge(...array_map(fn (array $rows): array => array_keys($rows), array_values(self::GROUPS)));
    }

    public static function ruleCode(string $row): ?string
    {
        foreach (self::GROUPS as $rows) {
            if (isset($rows[$row])) {
                return $rows[$row];
            }
        }

        return null;
    }

    /**
     * Les rôles réels derrière une colonne.
     *
     * @return list<string>
     */
    public static function roles(string $who): array
    {
        return $who === 'director' ? self::DIRECTION : [$who];
    }

    /**
     * Qui est prévenu dans une salle, par colonne.
     *
     * @return array<string, bool>
     */
    public function state(string $row, int $branchId): array
    {
        $roles = $this->switches->roles((string) self::ruleCode($row), $branchId);
        $state = [];
        foreach (self::WHO as $who) {
            $state[$who] = array_intersect(self::roles($who), $roles) !== [];
        }

        return $state;
    }

    /**
     * La carte pour une ou plusieurs salles : une case est allumée si elle l'est partout, « mixed »
     * si certaines salles seulement préviennent ce rôle.
     *
     * @param  list<int>  $branchIds
     * @return array<string, list<array{row: string, state: array<string, 'on'|'off'|'mixed'>}>>
     */
    public function for(array $branchIds): array
    {
        $grid = [];
        foreach (self::GROUPS as $group => $rows) {
            foreach (array_keys($rows) as $row) {
                $counts = array_fill_keys(self::WHO, 0);
                foreach ($branchIds as $branchId) {
                    foreach ($this->state($row, $branchId) as $who => $on) {
                        $counts[$who] += $on ? 1 : 0;
                    }
                }
                $state = [];
                foreach ($counts as $who => $n) {
                    $state[$who] = match (true) {
                        $branchIds !== [] && $n === count($branchIds) => 'on',
                        $n === 0 => 'off',
                        default => 'mixed',
                    };
                }
                $grid[$group][] = ['row' => $row, 'state' => $state];
            }
        }

        return $grid;
    }
}
