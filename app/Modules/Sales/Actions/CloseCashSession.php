<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Sales\Data\CashCount;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\CashGapLarge;
use App\Modules\Sales\Events\CashGapReported;
use App\Modules\Sales\Events\CashHandedOver;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\CashClosing;
use App\Modules\Sales\Models\CashSession;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\CashReport;
use App\Modules\Sales\Queries\CashRules;
use App\Modules\Sales\Queries\Denominations;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Ferme une caisse après un comptage à l'aveugle : l'attendu (fond + espèces reçues − rendues −
 * sorties) n'est figé qu'à ce moment. Au-delà de l'écart toléré, une explication est demandée et le
 * gérant est prévenu ; au-delà du seuil de la direction, elle l'est aussi. Le fond laissé reste dans
 * le tiroir pour la suite, le reste est remis à un gérant. Rien ne se ferme tout seul.
 */
final readonly class CloseCashSession
{
    public function __construct(
        private CashDrawers $drawers,
        private CashRules $rules,
        private StaffApprovals $approvals,
        private StaffDirectory $staff,
    ) {}

    public function handle(CashSession $session, CashCount $count, int $by): CashClosing
    {
        $currency = $session->currency;
        if ($count->coins !== null && Denominations::total($currency, $count->coins) !== $count->countedMinor) {
            throw SaleRefused::because('drawer_count_invalid');
        }
        if ($count->countedMinor < 0 || $count->countedMinor > 1_000_000_000) {
            throw SaleRefused::because('drawer_count_invalid');
        }
        if ($count->leftMinor < 0 || $count->leftMinor > $count->countedMinor) {
            throw SaleRefused::because('drawer_left_invalid');
        }
        $handed = $count->countedMinor - $count->leftMinor;
        // L'argent se remet à quelqu'un qui peut accorder les sorties de caisse (gérant, direction).
        if ($count->handedTo !== null && ! $this->approvals->allows($count->handedTo, $session->branch_id, 'sales.cash_out')) {
            throw SaleRefused::because('drawer_handed_to');
        }
        $checked = array_values(array_unique(array_filter(
            $count->checked,
            fn (string $m): bool => PaymentMethod::tryFrom($m) !== null && $m !== PaymentMethod::Cash->value,
        )));
        $note = mb_substr(trim($count->gapNote), 0, 300);

        $closing = DB::transaction(function () use ($session, $count, $handed, $checked, $note, $currency, $by): CashClosing {
            // Une seule fermeture par caisse, même si deux écrans ferment en même temps (clé unique).
            $locked = CashSession::query()->withoutGlobalScope('branch')->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if (CashClosing::query()->withoutGlobalScope('branch')->where('cash_session_id', $locked->id)->exists()) {
                throw SaleRefused::because('drawer_closed');
            }
            $expected = $this->drawers->summary($locked)->expected();
            $gap = Money::of($count->countedMinor, $currency)->minus($expected);
            $tolerance = $this->rules->gapTolerance($locked->branch_id, $currency);
            $big = abs($gap->amountMinor) > $tolerance->amountMinor;
            if ($big && $count->gapReason === null) {
                throw SaleRefused::because('drawer_gap_reason');
            }

            return CashClosing::query()->create([
                'cash_session_id' => $locked->id,
                'branch_id' => $locked->branch_id,
                'counted_minor' => $count->countedMinor,
                'first_counted_minor' => $count->firstCountedMinor !== null && $count->firstCountedMinor !== $count->countedMinor ? $count->firstCountedMinor : null,
                'coins' => $count->coins !== null ? array_filter($count->coins, fn (int $n): bool => $n > 0) : null,
                'expected_minor' => $expected->amountMinor,
                'currency' => $currency,
                'gap_reason' => $gap->isZero() ? null : $count->gapReason,
                'gap_note' => $note !== '' ? $note : null,
                'left_minor' => $count->leftMinor,
                'handed_minor' => $handed,
                'handed_to' => $handed > 0 ? $count->handedTo : null,
                'handover' => $count->handover,
                'checked' => $checked,
                'closed_by' => $by,
            ]);
        });

        $this->report($closing, $by);
        if ($closing->handed_minor > 0) {
            $cashier = $this->staff->names([$session->staff_id])[$session->staff_id] ?? '';
            CashHandedOver::dispatch($closing->id, $closing->branch_id, $closing->handed_to ?? $by, $closing->handed_minor, $closing->currency, $cashier, $closing->created_at, $by);
        }

        return $closing;
    }

    /** Un écart au-delà de l'écart toléré prévient le gérant ; au-delà du seuil, la direction aussi. */
    private function report(CashClosing $closing, int $by): void
    {
        $gap = $closing->gap();
        $size = abs($gap->amountMinor);
        if ($size <= $this->rules->gapTolerance($closing->branch_id, $closing->currency)->amountMinor) {
            return;
        }
        $locale = (string) config('app.locale');
        $name = $this->staff->names([$by])[$by] ?? '';
        $text = CashReport::signed($gap, $locale);
        $reason = trim(($closing->gap_reason?->label($locale) ?? '').($closing->gap_note !== null ? ' · '.$closing->gap_note : ''), ' ·');
        $link = route('drawer.index', ['fermeture' => $closing->public_id], false);
        CashGapReported::dispatch($closing->branch_id, $name, $text, $gap->amountMinor, $reason, $link, $by);
        if ($size > $this->rules->gapDirection($closing->branch_id, $closing->currency)->amountMinor) {
            CashGapLarge::dispatch($closing->branch_id, $name, $text, $gap->amountMinor, $reason, $link, $by);
        }
    }
}
