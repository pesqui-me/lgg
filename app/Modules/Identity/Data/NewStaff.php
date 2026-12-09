<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

use App\Modules\Identity\Enums\Role;

final readonly class NewStaff
{
    public function __construct(
        public string $name,
        public string $email,
        public Role $role,
        public ?int $branchId = null,
        public ?string $locale = null,
    ) {}
}
