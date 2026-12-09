<?php

declare(strict_types=1);

namespace App\Modules\Licensing\Facades;

use App\Modules\Licensing\Enums\LicenceState;
use App\Modules\Licensing\Enums\Module;
use Illuminate\Support\Facades\Facade;

/**
 * @method static bool allows(Module $module)
 * @method static LicenceState state(?\Carbon\CarbonImmutable $today = null)
 * @method static int maxBranches()
 * @method static bool coversDomain(string $host)
 *
 * @see \App\Modules\Licensing\Licence
 */
final class Licence extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \App\Modules\Licensing\Licence::class;
    }
}
