<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\SwitchBranch;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Choix de la succursale courante. Masqué pour qui n'en voit qu'une.
 */
final class BranchSwitcher extends Component
{
    public string $selected = '';

    /** « chrome » : dans le menu sombre de la gestion. */
    public string $variant = 'default';

    public function mount(BranchContext $context): void
    {
        $this->selected = (string) ($context->id() ?? '');
    }

    public function updatedSelected(SwitchBranch $switch): void
    {
        $staff = auth()->user();
        if (! $staff instanceof Staff) {
            return;
        }

        if ($switch->handle($staff, $this->selected === '' ? null : (int) $this->selected)) {
            $this->redirect(request()->header('Referer') ?: route('admin.home'));
        }
    }

    public function render(StaffAccess $access, Branches $branches): View
    {
        $staff = auth()->user();
        $visible = $staff instanceof Staff ? $access->branchIds($staff) : [];

        return view('identity::livewire.branch-switcher', [
            'branches' => $branches->names($visible),
            'canSeeAll' => $visible === null,
            'chrome' => $this->variant === 'chrome',
        ]);
    }
}
