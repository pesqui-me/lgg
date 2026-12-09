<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\AssignRole;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\ReactivateStaff;
use App\Modules\Identity\Actions\RevokeRole;
use App\Modules\Identity\Actions\SuspendStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Events\StaffInvited;
use App\Modules\Identity\Events\StaffRoleAssigned;
use App\Modules\Identity\Events\StaffSuspended;
use App\Modules\Identity\Exceptions\StaffActionRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;

beforeEach(function (): void {
    useLicence(['max_branches' => 2]);
    $create = app(CreateBranch::class);
    $this->branchA = $create->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = $create->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
});

function invite(string $email, Role $role, ?int $branchId, ?Staff $actor = null): Staff
{
    return app(InviteStaff::class)->handle(new NewStaff('Personne Démo', $email, $role, $branchId), $actor);
}

it('invite un membre du personnel avec son rôle, sans mot de passe', function (): void {
    Event::fake([StaffInvited::class, StaffRoleAssigned::class]);

    $manager = invite(' Gerant@Example.TEST ', Role::Manager, $this->branchA, $this->owner);

    expect($manager->email)->toBe('gerant@example.test')
        ->and($manager->password)->toBeNull()
        ->and(app(StaffAccess::class)->branchIds($manager))->toBe([$this->branchA]);

    Event::assertDispatched(StaffInvited::class, fn (StaffInvited $e): bool => $e->staffId === $manager->id && $e->invitedBy === $this->owner->id);
    Event::assertDispatched(StaffRoleAssigned::class, fn (StaffRoleAssigned $e): bool => $e->role === Role::Manager && $e->branchId === $this->branchA);
});

it('refuse une adresse déjà utilisée', function (): void {
    invite('owner@example.test', Role::Cashier, $this->branchA, $this->owner);
})->throws(StaffActionRefused::class);

it('exige une succursale pour un rôle de succursale, et aucune pour un rôle d\'organisation', function (): void {
    expect(fn () => invite('a@example.test', Role::Cashier, null, $this->owner))->toThrow(StaffActionRefused::class)
        ->and(fn () => invite('b@example.test', Role::Director, $this->branchA, $this->owner))->toThrow(StaffActionRefused::class)
        ->and(fn () => invite('c@example.test', Role::Cashier, 999, $this->owner))->toThrow(StaffActionRefused::class);
});

it('un gérant ne voit et ne gère que sa succursale', function (): void {
    $manager = invite('gerant@example.test', Role::Manager, $this->branchA, $this->owner);
    $access = app(StaffAccess::class);

    expect($access->allows($manager, Permission::OrganizationManageBranchSettings, $this->branchA))->toBeTrue()
        ->and($access->allows($manager, Permission::OrganizationManageBranchSettings, $this->branchB))->toBeFalse()
        ->and($access->allows($manager, Permission::OrganizationManageSettings))->toBeFalse()
        ->and($access->branchIds($this->owner))->toBeNull();

    // Il recrute une caissière chez lui, pas ailleurs, et ne nomme pas d'autre gérant.
    invite('caisse@example.test', Role::Cashier, $this->branchA, $manager);
    expect(fn () => invite('caisse-b@example.test', Role::Cashier, $this->branchB, $manager))->toThrow(StaffActionRefused::class)
        ->and(fn () => invite('gerant2@example.test', Role::Manager, $this->branchA, $manager))->toThrow(StaffActionRefused::class);
});

it('vérifie les permissions dans la succursale courante via Gate', function (): void {
    $manager = invite('gerant@example.test', Role::Manager, $this->branchA, $this->owner);
    $context = app(BranchContext::class);

    $context->set($this->branchA);
    expect(Gate::forUser($manager)->allows(Permission::IdentityManageBranchStaff->value))->toBeTrue();

    $context->set($this->branchB);
    expect(Gate::forUser($manager)->allows(Permission::IdentityManageBranchStaff->value))->toBeFalse();
});

it('un nouveau rôle dans la même succursale remplace l\'ancien', function (): void {
    $staff = invite('coach@example.test', Role::Coach, $this->branchA, $this->owner);

    app(AssignRole::class)->handle($staff, Role::Reception, $this->branchA, $this->owner);
    app(AssignRole::class)->handle($staff, Role::Cashier, $this->branchB, $this->owner);

    expect($staff->assignments()->pluck('role', 'branch_id')->map->value->all())
        ->toBe([$this->branchA => 'reception', $this->branchB => 'cashier']);
});

it('seul un propriétaire nomme un propriétaire, et il en reste toujours un', function (): void {
    $director = invite('direction@example.test', Role::Director, null, $this->owner);

    expect(fn () => invite('owner2@example.test', Role::Owner, null, $director))->toThrow(StaffActionRefused::class)
        ->and(fn () => app(RevokeRole::class)->handle($this->owner, null, $this->owner))->toThrow(StaffActionRefused::class)
        ->and(fn () => app(AssignRole::class)->handle($this->owner, Role::Director, null, $this->owner))->toThrow(StaffActionRefused::class)
        ->and(fn () => app(SuspendStaff::class)->handle($this->owner, $director))->toThrow(StaffActionRefused::class);
});

it('suspend puis réactive un compte : plus aucune permission entre les deux', function (): void {
    Event::fake([StaffSuspended::class]);
    $manager = invite('gerant@example.test', Role::Manager, $this->branchA, $this->owner);
    $access = app(StaffAccess::class);

    app(SuspendStaff::class)->handle($manager, $this->owner);
    $manager->refresh();

    expect($manager->isSuspended())->toBeTrue()
        ->and($access->allows($manager, Permission::OrganizationViewBranch, $this->branchA))->toBeFalse()
        ->and($access->branchIds($manager))->toBe([]);
    Event::assertDispatched(StaffSuspended::class);

    app(ReactivateStaff::class)->handle($manager, $this->owner);
    expect($access->allows($manager->refresh(), Permission::OrganizationViewBranch, $this->branchA))->toBeTrue();
});

it('on ne se suspend pas soi-même et un gérant ne suspend personne', function (): void {
    $manager = invite('gerant@example.test', Role::Manager, $this->branchA, $this->owner);
    $cashier = invite('caisse@example.test', Role::Cashier, $this->branchA, $this->owner);

    expect(fn () => app(SuspendStaff::class)->handle($this->owner, $this->owner))->toThrow(StaffActionRefused::class)
        ->and(fn () => app(SuspendStaff::class)->handle($cashier, $manager))->toThrow(StaffActionRefused::class);
});

it('retire un rôle de succursale', function (): void {
    $cashier = invite('caisse@example.test', Role::Cashier, $this->branchA, $this->owner);

    app(RevokeRole::class)->handle($cashier, $this->branchA, $this->owner);

    expect(app(StaffAccess::class)->branchIds($cashier))->toBe([]);
});
