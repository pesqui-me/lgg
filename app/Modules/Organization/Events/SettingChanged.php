<?php

declare(strict_types=1);

namespace App\Modules\Organization\Events;

use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un réglage a été surchargé ou est revenu à la valeur héritée ($new = null).
 */
final readonly class SettingChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $key,
        public SettingScope $scope,
        public int $scopeId,
        public string|int|bool|null $old,
        public string|int|bool|null $new,
        public ?int $changedBy,
    ) {}
}
