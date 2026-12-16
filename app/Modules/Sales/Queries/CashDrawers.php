<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Identity\Contracts\StationMode;
use App\Modules\Sales\Data\CashSummary;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\CashClosing;
use App\Modules\Sales\Models\CashSession;
use App\Modules\Sales\Models\SalePayment;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les caisses : celle du poste d'accueil où l'on est (ou, hors poste, celle de la personne), le fond
 * proposé à l'ouverture (laissé par la fermeture précédente) et le résumé d'une caisse.
 */
final readonly class CashDrawers
{
    public function __construct(private StationMode $stations) {}

    /** Le poste d'accueil de la session en cours, s'il y en a un. */
    public function station(): ?int
    {
        return $this->stations->current()?->id;
    }

    /** La caisse ouverte ici : celle du poste, sinon celle de la personne. */
    public function here(int $branchId, int $staffId): ?CashSession
    {
        return $this->open($branchId, $this->station(), $staffId);
    }

    public function open(int $branchId, ?int $stationId, int $staffId): ?CashSession
    {
        return $this->drawer(CashSession::query()->withoutGlobalScope('branch'), $branchId, $stationId, $staffId)
            ->whereDoesntHave('closing')
            ->latest('id')
            ->first();
    }

    /** L'identifiant de la caisse où entre (ou d'où sort) un encaissement fait par cette personne ici. */
    public function idFor(int $branchId, ?int $staffId): ?int
    {
        return $staffId === null ? null : $this->here($branchId, $staffId)?->id;
    }

    /** La dernière fermeture de ce tiroir : son fond laissé est proposé à l'ouverture suivante. */
    public function lastClosing(int $branchId, ?int $stationId, int $staffId): ?CashClosing
    {
        return CashClosing::query()->withoutGlobalScope('branch')
            ->whereHas('session', fn (Builder $q) => $this->drawer($q->withoutGlobalScope('branch'), $branchId, $stationId, $staffId))
            ->latest('id')
            ->first();
    }

    public function summary(CashSession $session): CashSummary
    {
        $zero = Money::zero($session->currency);
        $payments = $session->relationLoaded('payments') ? $session->payments : $session->payments()->get();
        $outs = $session->relationLoaded('outs') ? $session->outs : $session->outs()->get();

        $cashIn = $zero;
        $cashBack = $zero;
        $sales = [];
        $cashSales = [];
        $refunds = [];
        $others = [];
        foreach ($payments as $payment) {
            /** @var SalePayment $payment */
            $amount = $payment->amount();
            if ($payment->method === PaymentMethod::Cash) {
                if ($amount->isNegative()) {
                    $cashBack = $cashBack->minus($amount);
                    $refunds[$payment->sale_refund_id ?? $payment->id] = true;
                } else {
                    $cashIn = $cashIn->plus($amount);
                    $cashSales[$payment->sale_id] = true;
                }
            } else {
                $key = $payment->method->value;
                $others[$key] ??= ['amount' => $zero, 'count' => 0];
                $others[$key]['amount'] = $others[$key]['amount']->plus($amount);
                $others[$key]['count'] += $amount->isPositive() ? 1 : 0;
            }
            if ($amount->isPositive()) {
                $sales[$payment->sale_id] = true;
            }
        }

        return new CashSummary(
            float: $session->float(),
            cashIn: $cashIn,
            cashBack: $cashBack,
            outs: $outs->reduce(fn (Money $sum, $out): Money => $sum->plus($out->amount()), $zero),
            sales: count($sales),
            cashSales: count($cashSales),
            outCount: $outs->count(),
            refundCount: count($refunds),
            others: $others,
        );
    }

    /**
     * Le tiroir : celui du poste, ou hors poste celui de la personne.
     *
     * @template TModel of CashSession
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function drawer(Builder $query, int $branchId, ?int $stationId, int $staffId): Builder
    {
        $query->where('branch_id', $branchId);

        return $stationId !== null
            ? $query->where('station_id', $stationId)
            : $query->whereNull('station_id')->where('staff_id', $staffId);
    }
}
