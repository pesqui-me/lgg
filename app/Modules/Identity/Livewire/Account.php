<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\IssueStaffBadge;
use App\Modules\Identity\Actions\SetStationPin;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * « Mon compte » : ce que chaque personne règle pour elle-même (code de poste, badge d'équipe,
 * notifications).
 */
#[Layout('layouts::admin')]
final class Account extends Component
{
    public string $currentPin = '';

    public string $newPin = '';

    public string $confirmPin = '';

    public bool $saved = false;

    #[Locked]
    public bool $welcome = false;

    public bool $badgeRenewed = false;

    public function mount(IssueStaffBadge $badge): void
    {
        $this->welcome = request()->query('bienvenue') !== null;
        // Le badge d'équipe existe dès la première visite : rien à demander.
        $badge->handle($this->staff());
    }

    /** Badge perdu ou photographié : un nouveau code, l'ancien ne passe plus. */
    public function renewBadge(IssueStaffBadge $badge): void
    {
        $badge->handle($this->staff(), renew: true);
        $this->badgeRenewed = true;
    }

    public function savePin(SetStationPin $set): void
    {
        $this->saved = false;
        $this->resetErrorBag();

        if ($this->newPin !== $this->confirmPin) {
            $this->addError('confirmPin', Translate::text('identity::station.errors.mismatch'));

            return;
        }

        try {
            $set->handle($this->staff(), $this->newPin, $this->currentPin === '' ? null : $this->currentPin);
        } catch (StationRefused $e) {
            $field = $e->reason === 'current_pin' ? 'currentPin' : 'newPin';
            $this->addError($field, $e->getMessage());

            return;
        }

        $this->reset('currentPin', 'newPin', 'confirmPin');
        $this->saved = true;
        $this->welcome = false;
    }

    public function render(Branches $branches): View
    {
        $staff = $this->staff();
        $names = $branches->names();
        $roles = [];
        foreach ($staff->assignments()->get() as $assignment) {
            $label = Translate::text('identity::identity.roles.'.$assignment->role->value);
            $roles[] = $assignment->branch_id === null ? $label : $label.' · '.($names[$assignment->branch_id] ?? '');
        }

        return view('identity::livewire.account', [
            'staff' => $staff,
            'roles' => $roles,
            'hasPin' => $staff->station_pin !== null,
            'badge' => (string) $staff->badge_code,
            'pinDate' => $staff->station_pin_set_at?->settings(['locale' => app()->getLocale()])->isoFormat('D MMMM YYYY'),
        ])->title(Translate::text('identity::station.account.title'));
    }

    private function staff(): Staff
    {
        $staff = auth()->user();
        abort_unless($staff instanceof Staff, 403);

        return $staff;
    }
}
