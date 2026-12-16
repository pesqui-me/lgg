<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Models\CashClosing;
use App\Modules\Sales\Queries\CashReport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Le rapport d'une caisse fermée, à imprimer : à la personne qui l'a tenue et à ceux qui accordent
 * les sorties de caisse (gérant, direction), dans la salle regardée.
 */
final class CashReportController
{
    public function __invoke(string $closing, CashReport $report, StaffApprovals $approvals, Branding $branding): View
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $row = CashClosing::query()->with('session')->where('public_id', $closing)->first();
        abort_if($row === null, 404);
        $me = (int) Auth::id();
        $mine = $row->closed_by === $me || $row->session->staff_id === $me;
        abort_unless($mine || $approvals->allows($me, $row->branch_id, 'sales.cash_out'), 403);
        $locale = app()->getLocale();

        return view('sales::cash-report', [
            'report' => $report->for($row, $locale),
            'brand' => $branding->current(),
            'locale' => $locale,
        ]);
    }
}
