<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\DeclaredStation;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\Station;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Identity\Queries\StationDevices;
use App\Modules\Organization\Contracts\Branches;
use Illuminate\Support\Str;

/**
 * Un admin fait de l'appareil qu'il utilise un poste d'accueil partagé de la succursale.
 * Le jeton renvoyé va dans le cookie de l'appareil ; la base n'en garde que l'empreinte.
 */
final readonly class DeclareStation
{
    public function __construct(private StaffAccess $access, private Branches $branches) {}

    public function handle(Staff $actor, int $branchId, string $name): DeclaredStation
    {
        if (! $this->branches->exists($branchId)) {
            throw StationRefused::because('unknown_branch');
        }

        if (! $this->access->allows($actor, Permission::IdentityManageStations, $branchId)) {
            throw StationRefused::because('not_allowed');
        }

        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw StationRefused::because('name');
        }

        $token = Str::random(48);
        $station = Station::query()->withoutGlobalScope('branch')->create([
            'branch_id' => $branchId,
            'name' => $name,
            'token_hash' => StationDevices::fingerprint($token),
            'created_by' => $actor->id,
        ]);

        return new DeclaredStation($station, $token);
    }
}
