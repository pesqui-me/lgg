<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/** Qui accorde une dépense : le gérant de la salle, ou la direction. */
enum ApprovalLevel: string
{
    case Manager = 'manager';
    case Direction = 'direction';

    /** La permission de celui qui accorde à ce niveau (la direction accorde aussi au niveau du gérant). */
    public function ability(): string
    {
        return match ($this) {
            self::Manager => 'finance.approve',
            self::Direction => 'finance.configure',
        };
    }

    public function label(): string
    {
        return __('finance::finance.approvals.level.'.$this->value);
    }
}
