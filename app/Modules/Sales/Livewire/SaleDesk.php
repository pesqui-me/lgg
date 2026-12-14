<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\BranchClock;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Caisse : choisir le client, les offres, la remise éventuelle et les encaissements.
 * La vente se fait toujours dans la succursale choisie dans l'en-tête.
 */
#[Layout('layouts::admin')]
final class SaleDesk extends Component
{
    #[Url(as: 'client')]
    public string $clientRef = '';

    /** Offre déjà choisie, par son code (« Renouveler » depuis un scan ou une relance). */
    #[Url(as: 'offre')]
    public string $offerCode = '';

    public ?int $personId = null;

    public string $clientSearch = '';

    /** @var list<array{offer: string, startsOn: string}> */
    public array $lines = [];

    public string $discount = '';

    public string $discountReason = '';

    /** @var list<array{method: string, amount: string, reference: string}> */
    public array $payments = [];

    public string $note = '';

    public string $error = '';

    public function mount(Clients $clients, Offers $offers, BranchContext $context, BranchClock $clock): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        if ($this->clientRef !== '') {
            $this->personId = $clients->find($this->clientRef)?->id;
        }
        $offer = '';
        $branchId = $context->id();
        if ($this->offerCode !== '' && $branchId !== null) {
            foreach ($offers->forBranch($branchId) as $summary) {
                if ($summary->code === mb_strtoupper($this->offerCode)) {
                    $offer = $summary->publicId;
                }
            }
        }
        $this->lines = [['offer' => $offer, 'startsOn' => $clock->today($branchId)]];
        $this->payments = [['method' => PaymentMethod::Cash->value, 'amount' => '', 'reference' => '']];
    }

    public function pickClient(string $publicId, Clients $clients): void
    {
        $client = $clients->find($publicId);
        $this->personId = $client?->id;
        $this->clientRef = $client !== null ? $client->code : '';
        $this->clientSearch = '';
    }

    public function clearClient(): void
    {
        $this->personId = null;
        $this->clientRef = '';
    }

    public function addLine(BranchContext $context, BranchClock $clock): void
    {
        $this->lines[] = ['offer' => '', 'startsOn' => $clock->today($context->id())];
    }

    public function removeLine(int $index): void
    {
        $this->lines = array_values(array_filter($this->lines, fn (int $k): bool => $k !== $index, ARRAY_FILTER_USE_KEY));
    }

    public function addPayment(): void
    {
        $this->payments[] = ['method' => PaymentMethod::MobileMoney->value, 'amount' => '', 'reference' => ''];
    }

    public function removePayment(int $index): void
    {
        $this->payments = array_values(array_filter($this->payments, fn (int $k): bool => $k !== $index, ARRAY_FILTER_USE_KEY));
    }

    /** Met dans cette ligne d'encaissement tout ce qui reste à payer. */
    public function fillRest(int $index, Offers $offers, BranchContext $context, Settings $settings): void
    {
        $totals = $this->totals($offers, $context, $settings);
        if ($totals === null || ! isset($this->payments[$index])) {
            return;
        }
        $this->payments[$index]['amount'] = '';
        $others = $this->paidMinor($totals['currency']);
        $rest = max(0, $totals['total']->amountMinor - $others);
        $this->payments[$index]['amount'] = Money::of($rest, $totals['currency'])->toDecimalString();
    }

    public function save(RecordSale $record, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        if (trim($this->discount) !== '' && ! Gate::allows('sales.discount')) {
            abort(403);
        }
        $this->error = '';
        $branchId = $context->id();
        if ($branchId === null) {
            return;
        }
        if ($this->personId === null) {
            $this->error = __('sales::sales.errors.unknown_client');

            return;
        }

        try {
            $lines = [];
            foreach ($this->lines as $line) {
                if ($line['offer'] === '') {
                    continue;
                }
                $lines[] = new SaleLineInput($line['offer'], CarbonImmutable::parse($line['startsOn']));
            }
            $currency = $this->currency(app(Offers::class), $branchId);
            $payments = [];
            foreach ($this->payments as $payment) {
                if (trim($payment['amount']) === '') {
                    continue;
                }
                $payments[] = new PaymentInput(
                    PaymentMethod::from($payment['method']),
                    Money::fromDecimal($payment['amount'], $currency)->amountMinor,
                    $payment['reference'],
                );
            }
            $discount = trim($this->discount) === '' ? 0 : Money::fromDecimal($this->discount, $currency)->amountMinor;
            $id = auth()->id();
            $sale = $record->handle(new NewSale(
                $this->personId,
                $branchId,
                $lines,
                $payments,
                $discount,
                $this->discountReason,
                $this->note,
            ), is_int($id) ? $id : null);
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();

            return;
        } catch (InvalidArgumentException) {
            $this->error = __('sales::sales.errors.amount_unreadable');

            return;
        }

        $this->redirect(route('sales.show', $sale->public_id), navigate: true);
    }

    public function render(Clients $clients, Offers $offers, BranchContext $context, Settings $settings): View
    {
        $branchId = $context->id();
        $term = trim($this->clientSearch);

        return view('sales::livewire.desk', [
            'branchId' => $branchId,
            'client' => $this->personId !== null ? $clients->findById($this->personId) : null,
            // Les notes « à savoir » du client (« reste 5 000 F à régler ») se lisent avant d'encaisser.
            'toKnow' => $this->personId !== null ? $clients->toKnow($this->personId) : [],
            // Une carte étudiant expirée se voit avant de vendre un tarif étudiant.
            'warnings' => $this->personId !== null ? $clients->documentWarnings($this->personId) : [],
            'matches' => $this->personId === null && mb_strlen($term) >= 2 ? $clients->search($term, 6) : [],
            'offers' => $branchId !== null ? $offers->forBranch($branchId, app()->getLocale()) : [],
            'methods' => PaymentMethod::desk(),
            'totals' => $this->totals($offers, $context, $settings),
            'canDiscount' => Gate::allows('sales.discount'),
            'locale' => app()->getLocale(),
        ]);
    }

    /**
     * @return array{currency: string, subtotal: Money, discount: Money, total: Money, paid: Money, rest: Money, maxDiscount: int, credit: bool}|null
     */
    private function totals(Offers $offers, BranchContext $context, Settings $settings): ?array
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return null;
        }
        $currency = $this->currency($offers, $branchId);
        /** @var array<string, OfferSummary> $byId */
        $byId = [];
        foreach ($offers->forBranch($branchId, app()->getLocale()) as $offer) {
            $byId[$offer->publicId] = $offer;
        }
        $subtotal = 0;
        foreach ($this->lines as $line) {
            $subtotal += isset($byId[$line['offer']]) ? $byId[$line['offer']]->price->amountMinor : 0;
        }
        $discount = $this->minor($this->discount, $currency);
        $total = max(0, $subtotal - $discount);
        $paid = $this->paidMinor($currency);

        return [
            'currency' => $currency,
            'subtotal' => Money::of($subtotal, $currency),
            'discount' => Money::of($discount, $currency),
            'total' => Money::of($total, $currency),
            'paid' => Money::of($paid, $currency),
            'rest' => Money::of($total - $paid, $currency),
            'maxDiscount' => (int) $settings->get('sales.max_discount_percent', $branchId),
            'credit' => (bool) $settings->get('sales.allow_credit', $branchId),
        ];
    }

    private function currency(Offers $offers, int $branchId): string
    {
        $first = $offers->forBranch($branchId)[0] ?? null;

        return $first !== null ? $first->price->currency->code : (string) app(Settings::class)->get('organization.currency');
    }

    private function paidMinor(string $currency): int
    {
        $sum = 0;
        foreach ($this->payments as $payment) {
            $sum += $this->minor($payment['amount'], $currency);
        }

        return $sum;
    }

    private function minor(string $amount, string $currency): int
    {
        if (trim($amount) === '') {
            return 0;
        }
        try {
            return Money::fromDecimal($amount, $currency)->amountMinor;
        } catch (InvalidArgumentException) {
            return 0;
        }
    }
}
