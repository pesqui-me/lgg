<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

enum Gender: string
{
    case Female = 'f';
    case Male = 'm';
    case Other = 'x';
}
