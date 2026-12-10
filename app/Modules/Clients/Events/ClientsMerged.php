<?php

declare(strict_types=1);

namespace App\Modules\Clients\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Un doublon a été fusionné : chaque module rattache ses données de `$removedId` à `$keptId`.
 */
final readonly class ClientsMerged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $keptId,
        public int $removedId,
        public ?int $by = null,
    ) {}
}
