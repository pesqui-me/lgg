<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

enum EntitlementSource: string
{
    case Desk = 'desk';
    case Online = 'online';
    case Import = 'import';
}
