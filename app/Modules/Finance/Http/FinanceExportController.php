<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http;

use App\Modules\Finance\Queries\AccountBoard;
use App\Modules\Finance\Queries\LedgerExport;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Spreadsheet\SpreadsheetWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Exporte en Excel les opérations des comptes que la personne voit (salle choisie en haut de l'écran),
 * du jour « du » au jour « au » inclus, dans le fuseau de l'entreprise. Un an au plus.
 */
final class FinanceExportController
{
    public const int MAX_DAYS = 366;

    public function __invoke(Request $request, AccountBoard $board, LedgerExport $export, BranchContext $context, Settings $settings): BinaryFileResponse
    {
        abort_unless(Gate::allows('finance.view'), 403);
        $tz = (string) $settings->get('organization.timezone');
        $today = CarbonImmutable::now($tz);
        $from = $this->day((string) $request->string('du'), $tz) ?? $today->startOfMonth();
        $to = $this->day((string) $request->string('au'), $tz) ?? $today;
        if ($to->lessThan($from)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $from = $to->subDays(self::MAX_DAYS - 1);
        }

        $ids = [];
        foreach ($board->groups($context->id(), Gate::allows('finance.configure')) as $group) {
            foreach ($group['accounts'] as $row) {
                $ids[] = $row['account']->id;
            }
        }

        $path = SpreadsheetWriter::xlsx($export->header(), $export->rows($ids, $from->startOfDay(), $to->endOfDay(), $tz), Translate::text('finance::finance.export.sheet'));
        $name = Translate::text('finance::finance.export.file', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]).'.xlsx';

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }

    private function day(string $typed, string $tz): ?CarbonImmutable
    {
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $typed, $tz);
        } catch (Throwable) {
            return null;
        }

        return $day instanceof CarbonImmutable && $day->format('Y-m-d') === $typed ? $day : null;
    }
}
