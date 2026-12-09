<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Licensing\Licence;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Events\BranchCreated;
use App\Modules\Organization\Exceptions\CannotCreateBranch;
use App\Modules\Organization\Models\Branch;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Crée une succursale, dans la limite fixée par la licence.
 */
final readonly class CreateBranch
{
    public function __construct(private Licence $licence) {}

    public function handle(NewBranch $data, ?int $createdBy = null): Branch
    {
        $code = strtoupper(trim($data->code));

        if (! in_array($data->timezone, DateTimeZone::listIdentifiers(), true)) {
            throw CannotCreateBranch::invalidTimezone($data->timezone);
        }

        return DB::transaction(function () use ($data, $code, $createdBy): Branch {
            // Verrou : deux créations simultanées ne dépassent pas la limite de la licence.
            $existing = Branch::query()->lockForUpdate()->count();
            if ($existing >= $this->licence->maxBranches()) {
                throw CannotCreateBranch::licenceLimit($this->licence->maxBranches());
            }

            if (Branch::withTrashed()->where('code', $code)->exists()) {
                throw CannotCreateBranch::codeTaken($code);
            }

            $branch = Branch::query()->create([
                'code' => $code,
                'name' => trim($data->name),
                'timezone' => $data->timezone,
                'city' => $data->city,
                'address' => $data->address,
                'phone' => $data->phone,
            ]);

            BranchCreated::dispatch($branch->id, $branch->code, $createdBy);

            return $branch;
        });
    }
}
