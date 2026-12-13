<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\DeclareStation;
use App\Modules\Identity\Actions\ResetStationPin;
use App\Modules\Identity\Actions\RevokeStation;
use App\Modules\Identity\Actions\UnlockStationProfile;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Http\StationSession;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\Station;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Identity\Queries\StationDevices;
use App\Modules\Identity\Queries\StationTeamStatus;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages · Postes d'accueil : les admins déclarent et retirent les postes ; les gérants
 * débloquent ou effacent le code de poste de leur équipe.
 */
#[Layout('layouts::admin')]
final class Stations extends Component
{
    public string $branchId = '';

    public string $name = '';

    public string $notice = '';

    public function mount(Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::any([Permission::IdentityManageStations->value, Permission::IdentityManageBranchStaff->value]), 403);

        $ids = $branches->activeIds();
        $current = $context->id() ?? ($ids[0] ?? null);
        $this->branchId = $current === null ? '' : (string) $current;
        if ($current !== null) {
            // « Accueil Calavi », puis « Accueil Calavi 2 » si ce nom est déjà pris.
            $base = Translate::text('identity::station.admin.name_default', ['branch' => $branches->names([$current])[$current] ?? '']);
            $taken = Station::query()->withoutGlobalScope('branch')->whereNull('revoked_at')->where('name', 'like', $base.'%')->count();
            $this->name = $taken === 0 ? $base : $base.' '.($taken + 1);
        }
    }

    public function declare(DeclareStation $declare): void
    {
        try {
            $declared = $declare->handle($this->actor(), (int) $this->branchId, $this->name);
        } catch (StationRefused $e) {
            $this->addError($e->reason === 'name' ? 'name' : 'branchId', $e->getMessage());

            return;
        }

        Cookie::queue(Cookie::make(StationDevices::COOKIE, $declared->token, StationDevices::COOKIE_DAYS * 24 * 60, httpOnly: true));
        StationSession::lock();
        $this->redirectRoute('station.lock', navigate: false);
    }

    public function revoke(int $stationId, RevokeStation $revoke): void
    {
        $station = Station::query()->find($stationId);
        if ($station === null) {
            return;
        }

        try {
            $revoke->handle($this->actor(), $station);
            $this->notice = Translate::text('identity::station.admin.revoked');
        } catch (StationRefused $e) {
            $this->notice = $e->getMessage();
        }
    }

    public function unlock(string $publicId, UnlockStationProfile $unlock): void
    {
        $this->onPerson($publicId, function (Staff $target) use ($unlock): void {
            $unlock->handle($this->actor(), $target);
            $this->notice = Translate::text('identity::station.admin.unlocked', ['name' => $target->name]);
        });
    }

    public function resetPin(string $publicId, ResetStationPin $reset): void
    {
        $this->onPerson($publicId, function (Staff $target) use ($reset): void {
            $reset->handle($this->actor(), $target);
            $this->notice = Translate::text('identity::station.admin.reset_done', ['name' => $target->name]);
        });
    }

    public function render(Branches $branches, BranchContext $context, StationDevices $devices, StationTeamStatus $team, StaffAccess $access): View
    {
        $actor = $this->actor();
        $canDeclare = Gate::allows(Permission::IdentityManageStations->value);
        $names = $branches->names();
        $here = $devices->find(request()->cookie(StationDevices::COOKIE));

        return view('identity::livewire.stations', [
            'canDeclare' => $canDeclare,
            'here' => $here,
            'branchNames' => $names,
            'declarable' => array_filter(
                $names,
                fn (int $id): bool => $access->allows($actor, Permission::IdentityManageStations, $id),
                ARRAY_FILTER_USE_KEY,
            ),
            'stations' => $canDeclare
                ? Station::query()->whereNull('revoked_at')->with('lastStaff')->orderBy('name')->get()
                : collect(),
            'team' => $team->forActor($actor, $context->id()),
        ])->title(Translate::text('identity::station.admin.title'));
    }

    private function onPerson(string $publicId, callable $do): void
    {
        $target = Staff::query()->where('public_id', $publicId)->first();
        if ($target === null) {
            return;
        }

        try {
            $do($target);
        } catch (StationRefused $e) {
            $this->notice = $e->getMessage();
        }
    }

    private function actor(): Staff
    {
        $staff = auth()->user();
        abort_unless($staff instanceof Staff, 403);

        return $staff;
    }
}
