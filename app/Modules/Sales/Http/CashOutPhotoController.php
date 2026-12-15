<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Sales\Actions\RecordCashOut;
use App\Modules\Sales\Models\CashOut;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Sert la photo du justificatif d'une sortie de caisse : à la personne qui l'a faite et à ceux qui
 * accordent les sorties (gérant, direction), dans la salle regardée. Jamais en public.
 */
final class CashOutPhotoController
{
    public function __invoke(string $out, StaffApprovals $approvals): Response
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $row = CashOut::query()->where('public_id', $out)->first();
        abort_if($row === null || $row->photo_path === null, 404);
        $me = (int) Auth::id();
        abort_unless($row->created_by === $me || $approvals->allows($me, $row->branch_id, 'sales.cash_out'), 403);
        $disk = Storage::disk(RecordCashOut::DISK);
        abort_unless($disk->exists($row->photo_path), 404);

        return response((string) $disk->get($row->photo_path), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
