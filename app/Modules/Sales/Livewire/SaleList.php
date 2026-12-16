<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\Quotes;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ventes du jour de la succursale choisie (toutes en vue consolidée), avec l'encaissé par moyen.
 */
#[Layout('layouts::admin')]
final class SaleList extends Component
{
    #[Url(as: 'jour')]
    public string $day = '';

    public function mount(BranchContext $context, BranchClock $clock): void
    {
        abort_unless(Gate::allows('sales.view'), 403);
        if ($this->day === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->day)) {
            $this->day = $clock->today($context->id());
        }
    }

    public function shift(int $days): void
    {
        $this->day = CarbonImmutable::parse($this->day)->addDays($days)->toDateString();
    }

    public function render(BranchContext $context, BranchClock $clock, BranchCodes $codes, Clients $clients, Branches $branches): View
    {
        $branchId = $context->id();
        [$from, $to] = $clock->dayRange($this->day, $branchId);

        $sales = Sale::query()->with(['payments', 'refunds'])
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->orderByDesc('created_at')->get();

        // Encaissé du jour par moyen : les paiements du jour, y compris sur des ventes plus anciennes.
        $byMethod = [];
        $currency = $sales->first()->currency ?? null;
        foreach (SalePayment::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->get() as $p) {
            $currency ??= $p->currency;
            $byMethod[$p->method->value] = ($byMethod[$p->method->value] ?? 0) + $p->amount_minor;
        }
        $methods = [];
        foreach (PaymentMethod::cases() as $m) {
            if (isset($byMethod[$m->value]) && $currency !== null) {
                $methods[] = ['label' => $m->label(), 'amount' => Money::of($byMethod[$m->value], $currency)];
            }
        }

        $names = [];
        foreach ($sales->pluck('person_id')->filter()->unique() as $id) {
            $card = $clients->findById((int) $id);
            $names[(int) $id] = $card !== null ? $card->name : '';
        }

        return view('sales::livewire.list', [
            'sales' => $sales,
            'names' => $names,
            'codes' => $codes,
            'branchNames' => $branchId === null ? $branches->names() : [],
            'methods' => $methods,
            'total' => $currency !== null ? Money::of(array_sum($byMethod), $currency) : null,
            'isToday' => $this->day === $clock->today($branchId),
            'dayDate' => CarbonImmutable::parse($this->day),
            'tz' => fn (int $id): string => $clock->timezone($id),
            'canSell' => Gate::allows('sales.sell') && $branchId !== null,
            'locale' => app()->getLocale(),
            // Les pro-formas en cours (pas vendus, pas expirés) : à transformer quand l'entreprise paie.
            'openQuotes' => $branchId !== null ? app(Quotes::class)->counts($branchId)['open'] : 0,
        ]);
    }
}
