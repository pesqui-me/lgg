<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Events\StaffInvited;
use App\Modules\Identity\Exceptions\StaffActionRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use Illuminate\Support\Facades\DB;

/**
 * Crée le compte d'un membre du personnel avec son premier rôle. Le mot de passe est choisi
 * par la personne à l'acceptation de l'invitation (lien envoyé par le module Notifications).
 *
 * $actor null = installation (assistant de première installation, commande).
 */
final readonly class InviteStaff
{
    public function __construct(
        private AssignRole $assignRole,
        private StaffAccess $access,
    ) {}

    public function handle(NewStaff $data, ?Staff $actor = null): Staff
    {
        $email = mb_strtolower(trim($data->email));

        if ($actor !== null && ! $this->access->canManageRole($actor, $data->role, $data->branchId)) {
            throw StaffActionRefused::notAllowed();
        }

        return DB::transaction(function () use ($data, $email, $actor): Staff {
            if (Staff::withTrashed()->where('email', $email)->exists()) {
                throw StaffActionRefused::emailTaken($email);
            }

            $staff = Staff::query()->create([
                'name' => trim($data->name),
                'email' => $email,
                'locale' => $data->locale,
            ]);

            $this->assignRole->handle($staff, $data->role, $data->branchId, $actor);

            StaffInvited::dispatch($staff->id, $actor?->id);

            return $staff->refresh();
        });
    }
}
