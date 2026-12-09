<?php

declare(strict_types=1);

namespace App\Modules\Organization\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class BranchCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $branchId,
        public string $code,
        public ?int $createdBy,
    ) {}
}
