<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\CompleteLogin;
use App\Modules\Identity\Actions\OpenStation;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Http\StationSession;
use App\Modules\Identity\Models\Station;
use App\Modules\Identity\Queries\StationDevices;
use App\Modules\Identity\Queries\StationModeQuery;
use App\Modules\Identity\Queries\StationTeam;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Écran verrouillé du poste d'accueil partagé : on touche son nom, on tape son code.
 */
#[Layout('layouts::auth')]
final class StationLock extends Component
{
    #[Locked]
    public ?int $picked = null;

    /** Heure du verrouillage qui vient d'avoir lieu (affichée tant que l'écran est ouvert). */
    #[Locked]
    public ?int $lockedAt = null;

    /** Verrou dû à l'inactivité (sinon à un geste). */
    #[Locked]
    public bool $lockedIdle = false;

    public function mount(): void
    {
        $lockedAt = session(StationSession::LOCKED_AT);
        $this->lockedAt = is_int($lockedAt) ? $lockedAt : null;
        $this->lockedIdle = session(StationSession::LOCKED_IDLE) === true;

        if (auth()->check()) {
            $this->redirectRoute('admin.home', navigate: false);

            return;
        }

        if ($this->station() === null) {
            $this->redirectRoute('login', navigate: false);
        }
    }

    public function pick(int $staffId, StationTeam $team): void
    {
        $station = $this->station();
        if ($station === null) {
            $this->redirectRoute('login', navigate: false);

            return;
        }

        $ids = array_map(fn ($m): int => $m->id, $team->members($station));
        $this->picked = in_array($staffId, $ids, true) ? $staffId : null;
        $this->resetErrorBag();
    }

    public function unpick(): void
    {
        $this->picked = null;
        $this->resetErrorBag();
    }

    public function open(string $pin, OpenStation $open, CompleteLogin $complete): void
    {
        $station = $this->station();
        if ($station === null || $this->picked === null) {
            $this->redirectRoute('login', navigate: false);

            return;
        }

        try {
            $staff = $open->handle($station, $this->picked, $pin);
        } catch (StationRefused $e) {
            $this->addError('pin', $e->getMessage());
            $this->dispatch('station-pin-refused');

            return;
        }

        $complete->handle($staff, false);
        session()->regenerate();
        StationSession::start($station->id);
        $this->redirectRoute('admin.home', navigate: false);
    }

    public function render(StationTeam $team, Branches $branches, StationModeQuery $mode): View
    {
        $station = $this->station();
        $members = $station === null ? [] : $team->members($station);
        $timezone = ($station === null ? null : $branches->timezone($station->branch_id)) ?? (string) config('app.timezone');
        $now = CarbonImmutable::now($timezone)->settings(['locale' => app()->getLocale()]);
        $picked = null;
        foreach ($members as $member) {
            if ($member->id === $this->picked) {
                $picked = $member;
            }
        }

        return view('identity::livewire.station-lock', [
            'station' => $station,
            'branch' => $station === null ? '' : (string) ($branches->names([$station->branch_id])[$station->branch_id] ?? ''),
            'members' => $members,
            'person' => $picked,
            'timezone' => $timezone,
            'now' => $now,
            'evening' => $now->hour < 5 || $now->hour >= 18,
            'lockedTime' => $this->lockedAt === null ? null : CarbonImmutable::createFromTimestamp($this->lockedAt, $timezone),
            'minutes' => $station === null ? 5 : intdiv($mode->lockSeconds($station->branch_id), 60),
        ])->title(Translate::text('identity::station.lock.eyebrow'));
    }

    private function station(): ?Station
    {
        return app(StationDevices::class)->find(request()->cookie(StationDevices::COOKIE));
    }
}
