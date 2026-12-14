<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use App\Modules\Organization\Contracts\Branches;

/**
 * Modifie une fiche client. Le code ne change jamais.
 */
final readonly class UpdateClient
{
    public function __construct(
        private NormalizeClient $normalize,
        private Branches $branches,
    ) {}

    public function handle(Person $person, ClientInput $input): Person
    {
        if ($person->merged_into_id !== null) {
            throw ClientRefused::because('merged');
        }
        if ($input->homeBranchId !== null && ! $this->branches->exists($input->homeBranchId)) {
            throw ClientRefused::because('unknown_branch');
        }
        if ($input->referrerId !== null && ($input->referrerId === $person->id
            || ! Person::query()->whereKey($input->referrerId)->whereNull('merged_into_id')->exists())) {
            throw ClientRefused::because('unknown_referrer');
        }
        $person->fill($this->normalize->handle($input))->save();

        return $person;
    }
}
