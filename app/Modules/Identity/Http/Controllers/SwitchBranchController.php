<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\SwitchBranch;
use App\Modules\Identity\Http\StationSession;
use App\Modules\Identity\Models\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * « Voir le club » depuis l'accueil de toutes les succursales : on passe sur ce club.
 */
final class SwitchBranchController
{
    public function __invoke(Request $request, SwitchBranch $switch): RedirectResponse
    {
        $staff = $request->user();
        // Un poste partagé reste sur sa succursale.
        abort_if(! $staff instanceof Staff || StationSession::active(), 403);

        $branch = $request->input('branch');
        $branchId = is_string($branch) && ctype_digit($branch) ? (int) $branch : null;

        $switch->handle($staff, $branchId);

        return redirect()->route('admin.home');
    }
}
