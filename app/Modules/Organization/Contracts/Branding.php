<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use App\Modules\Organization\Data\Brand;

interface Branding
{
    public function current(): Brand;
}
