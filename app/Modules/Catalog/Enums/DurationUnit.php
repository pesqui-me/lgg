<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

enum DurationUnit: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
}
