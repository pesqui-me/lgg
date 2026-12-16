<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/** L'exception d'une catégorie aux paliers de la salle (ex. salaires : toujours la direction, avant). */
enum CategoryApproval: string
{
    case DirectionBefore = 'direction_before';
    case DirectionAfter = 'direction_after';
    case Free = 'free';

    public function label(): string
    {
        return __('finance::finance.approvals.exception.'.$this->value);
    }
}
