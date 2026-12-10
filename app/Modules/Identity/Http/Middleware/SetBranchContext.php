<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Support\Branches\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fixe la succursale courante de la requête à partir de la session, en ne gardant qu'une
 * succursale que la personne voit. Un compte suspendu ou sans rôle est déconnecté.
 */
final readonly class SetBranchContext
{
    public const string SESSION_KEY = 'branch_id';

    public const string ALL = 'all';

    public function __construct(
        private StaffAccess $access,
        private BranchContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user();
        if (! $staff instanceof Staff) {
            return $next($request);
        }

        $visible = $this->access->branchIds($staff);
        if ($visible === [] || $staff->isSuspended()) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }

        $chosen = $request->session()->get(self::SESSION_KEY);

        if ($visible === null) {
            // Rôle d'organisation : vue consolidée par défaut, ou la succursale choisie.
            $this->context->set(is_int($chosen) ? $chosen : null);
        } else {
            $branchId = is_int($chosen) && in_array($chosen, $visible, true) ? $chosen : $visible[0];
            $request->session()->put(self::SESSION_KEY, $branchId);
            $this->context->set($branchId);
        }

        return $next($request);
    }
}
