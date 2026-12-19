<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Actions\UpdateClubPage;
use App\Modules\Site\Exceptions\SiteRefused;
use App\Modules\Site\Queries\ClubPages;
use App\Modules\Site\Queries\Reservations;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Studio du site, partie « page de chaque club » : repère, position, affluence publique et délai
 * pour payer une réservation à l'accueil.
 */
final class ClubPagesStudio extends Component
{
    /** @var array<int, array{landmark: array<string, string>, position: string, crowd: bool, hours: int|string}> */
    public array $clubs = [];

    public ?int $savedClub = null;

    public function mount(Branches $branches, ClubPages $pages, Reservations $reservations): void
    {
        $this->authorizeAccess();
        foreach ($branches->directory() as $club) {
            $row = $pages->stored($club->id);
            $this->clubs[$club->id] = [
                'landmark' => $row?->landmark->values ?? [],
                'position' => $row !== null && $row->latitude !== null ? $row->latitude.', '.$row->longitude : '',
                'crowd' => $row !== null && $row->show_crowd,
                'hours' => $reservations->hours($club->id),
            ];
        }
    }

    public function save(int $branchId, UpdateClubPage $update): void
    {
        $this->authorizeAccess();
        $this->savedClub = null;
        $this->validate([
            'clubs.'.$branchId.'.landmark.*' => ['nullable', 'string', 'max:160'],
            'clubs.'.$branchId.'.position' => ['nullable', 'string', 'max:300'],
            'clubs.'.$branchId.'.crowd' => ['boolean'],
            'clubs.'.$branchId.'.hours' => ['required', 'integer', 'min:'.Reservations::HOURS_MIN, 'max:'.Reservations::HOURS_MAX],
        ]);
        $club = $this->clubs[$branchId] ?? null;
        if ($club === null) {
            return;
        }

        try {
            $saved = $update->handle($branchId, array_map('strval', $club['landmark']), (string) $club['position'], (bool) $club['crowd'], $this->actorId(), (int) $club['hours']);
        } catch (SiteRefused $e) {
            $this->addError('clubs.'.$branchId.'.position', $e->getMessage());

            return;
        }
        $this->clubs[$branchId]['position'] = $saved->latitude !== null ? $saved->latitude.', '.$saved->longitude : '';
        $this->savedClub = $branchId;
    }

    public function render(Branches $branches): View
    {
        return view('site::livewire.club-pages', [
            'directory' => $branches->directory(),
            'locales' => (array) config('app.supported_locales', ['fr']),
            'main' => (string) config('app.locale', 'fr'),
        ]);
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }

    private function authorizeAccess(): void
    {
        abort_unless(Gate::allows('site.manage'), 403);
    }
}
