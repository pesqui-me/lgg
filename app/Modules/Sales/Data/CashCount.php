<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Sales\Enums\CashGapReason;

/**
 * La fermeture demandée : le comptage (par coupures, ou le total tapé), l'explication d'un écart,
 * le fond laissé dans le tiroir, à qui le reste est remis, passation ou fin de journée, et les
 * moyens hors espèces pointés.
 */
final readonly class CashCount
{
    /**
     * @param  array<string, int>|null  $coins  clé de coupure (b10000, p500…) => nombre ; null : total tapé
     * @param  list<string>  $checked  moyens pointés (mobile_money, card…)
     * @param  int|null  $firstCountedMinor  le comptage fait avant de voir l'attendu, s'il a changé depuis
     */
    public function __construct(
        public int $countedMinor,
        public ?array $coins,
        public int $leftMinor,
        public ?int $handedTo = null,
        public bool $handover = false,
        public ?CashGapReason $gapReason = null,
        public string $gapNote = '',
        public array $checked = [],
        public ?int $firstCountedMinor = null,
    ) {}
}
