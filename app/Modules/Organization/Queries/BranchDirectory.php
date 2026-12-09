<?php

declare(strict_types=1);

namespace App\Modules\Organization\Queries;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Models\Branch;

final readonly class BranchDirectory implements Branches
{
    public function exists(int $branchId): bool
    {
        return Branch::query()->whereKey($branchId)->exists();
    }

    public function activeIds(): array
    {
        return array_values(array_map(intval(...), Branch::query()->orderBy('id')->pluck('id')->all()));
    }

    public function timezone(int $branchId): ?string
    {
        $timezone = Branch::query()->whereKey($branchId)->value('timezone');

        return is_string($timezone) ? $timezone : null;
    }

    public function names(?array $ids = null): array
    {
        $names = [];
        foreach (Branch::query()->when($ids !== null, fn ($q) => $q->whereKey($ids))->orderBy('name')->get(['id', 'name']) as $branch) {
            $names[$branch->id] = $branch->name;
        }

        return $names;
    }
}
