<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Modules\Access\Actions\SyncOfflinePassages;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\DeskList;
use App\Support\Branches\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Le poste d'accueil sans internet : il garde la liste du jour (rafraîchie toutes les 15 minutes)
 * et, au retour du réseau, envoie les passages vérifiés hors ligne. Mince : lire, appeler, répondre.
 */
final class DeskOfflineController
{
    private const array HEADERS = ['Cache-Control' => 'private, no-cache, no-store'];

    public function list(BranchContext $context, AccessRules $rules, DeskList $list): JsonResponse
    {
        $branchId = self::branch($context);
        abort_unless($rules->offlineDesk($branchId), 404);

        return response()->json($list->for($branchId), 200, self::HEADERS);
    }

    public function sync(Request $request, BranchContext $context, SyncOfflinePassages $sync): JsonResponse
    {
        $branchId = self::branch($context);
        /** @var array{passages: list<array{id: string, code: string, at: int, local: string, verdict?: string|null}>} $data */
        $data = $request->validate([
            'passages' => ['required', 'array', 'max:'.SyncOfflinePassages::MAX],
            'passages.*.id' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
            'passages.*.code' => ['required', 'string', 'max:160'],
            'passages.*.at' => ['required', 'integer', 'min:0'],
            'passages.*.local' => ['required', 'string', 'in:'.implode(',', SyncOfflinePassages::LOCAL)],
            'passages.*.verdict' => ['nullable', 'string', 'max:20'],
        ]);
        $by = Auth::id();

        return response()->json($sync->handle($branchId, $data['passages'], is_int($by) ? $by : null), 200, self::HEADERS);
    }

    private static function branch(BranchContext $context): int
    {
        abort_unless(Gate::allows('entitlements.enter'), 403);
        $branchId = $context->id();
        abort_if($branchId === null, 409);

        return $branchId;
    }
}
