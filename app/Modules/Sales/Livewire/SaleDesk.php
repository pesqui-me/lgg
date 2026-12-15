<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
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

    /** Code promo appliqué à la vente (vide = aucun). */
    public string $promoCode = '';

    /** Ce que l'accueil tape avant « Appliquer ». */
    public string $codeInput = '';

    public string $codeMessage = '';

    public bool $codeOk = false;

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
            $offer = $offers->findByCode($this->offerCode, $branchId)->publicId ?? '';
            // Une offre réservée à une convention ne se propose qu'à ses membres.
            if ($offer !== '' && ! array_key_exists($offer, $this->quotes($offers, $branchId))) {
                $offer = '';
            }
        }
        $this->lines = [['offer' => $offer, 'startsOn' => $clock->today($branchId)]];
        $this->payments = [['method' => PaymentMethod::Cash->value, 'amount' => '', 'reference' => '']];
    }

    public function pickClient(string $publicId, Clients $clients, Offers $offers, BranchContext $context): void
    {
        $client = $clients->find($publicId);
        $this->personId = $client?->id;
        $this->clientRef = $client !== null ? $client->code : '';
        $this->clientSearch = '';
        $this->dropUnavailable($offers, $context);
    }

    public function clearClient(Offers $offers, BranchContext $context): void
    {
        $this->personId = null;
        $this->clientRef = '';
        $this->dropUnavailable($offers, $context);
    }

    /** Le client donne un code promo : il vaut si la promotion est en cours ici, au comptoir. */
    public function applyCode(Offers $offers, BranchContext $context): void
    {
        $code = mb_strtoupper(trim($this->codeInput));
        $branchId = $context->id();
        if ($code === '' || $branchId === null) {
            $this->clearCode();

            return;
        }
        $label = $offers->promoCode($code, $branchId, false, app()->getLocale());
        $this->codeOk = $label !== null;
        $this->promoCode = $label !== null ? $code : '';
        $this->codeInput = $code;
        $this->codeMessage = $label !== null
            ? __('sales::sales.desk.code_ok', ['label' => $label])
            : __('sales::sales.desk.code_unknown', ['code' => $code]);
    }

    public function clearCode(): void
    {
        $this->reset('promoCode', 'codeInput', 'codeMessage', 'codeOk');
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
                $this->promoCode !== '' ? $this->promoCode : null,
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
        $quotes = $branchId !== null ? $this->quotes($offers, $branchId) : [];
        $client = $this->personId !== null ? $clients->findById($this->personId) : null;

        return view('sales::livewire.desk', [
            'branchId' => $branchId,
            'client' => $client,
            // Les notes « à savoir » du client (« reste 5 000 F à régler ») se lisent avant d'encaisser.
            'toKnow' => $this->personId !== null ? $clients->toKnow($this->personId) : [],
            // Une carte étudiant expirée se voit avant de vendre un tarif étudiant.
            'warnings' => $this->personId !== null ? $clients->documentWarnings($this->personId) : [],
            'matches' => $this->personId === null && mb_strlen($term) >= 2 ? $clients->search($term, 6) : [],
            'offers' => array_values($quotes),
            // Ce qui explique le prix de chaque ligne : tarif appliqué, tarif plus cher, pièce à mettre à jour.
            'picked' => array_map(fn (array $line): ?PriceQuote => $quotes[$line['offer']] ?? null, $this->lines),
            'clientUrl' => $client !== null ? route('clients.show', $client->publicId) : null,
            'methods' => PaymentMethod::desk(),
            'totals' => $this->totals($offers, $context, $settings, $quotes),
            'canDiscount' => Gate::allows('sales.discount'),
            'locale' => app()->getLocale(),
        ]);
    }

    /**
     * @param  array<string, PriceQuote>|null  $quotes
     * @return array{currency: string, list: Money, reduced: Money, subtotal: Money, discount: Money, total: Money, paid: Money, rest: Money, maxDiscount: int, credit: bool}|null
     */
    private function totals(Offers $offers, BranchContext $context, Settings $settings, ?array $quotes = null): ?array
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return null;
        }
        $currency = $this->currency($offers, $branchId);
        $quotes ??= $this->quotes($offers, $branchId);
        $list = 0;
        $subtotal = 0;
        foreach ($this->lines as $line) {
            $quote = $quotes[$line['offer']] ?? null;
            $list += $quote !== null ? $quote->offer->price->amountMinor : 0;
            $subtotal += $quote !== null ? $quote->price->amountMinor : 0;
        }
        $discount = $this->minor($this->discount, $currency);
        $total = max(0, $subtotal - $discount);
        $paid = $this->paidMinor($currency);

        return [
            'currency' => $currency,
            'list' => Money::of($list, $currency),
            'reduced' => Money::of($list - $subtotal, $currency),
            'subtotal' => Money::of($subtotal, $currency),
            'discount' => Money::of($discount, $currency),
            'total' => Money::of($total, $currency),
            'paid' => Money::of($paid, $currency),
            'rest' => Money::of($total - $paid, $currency),
            'maxDiscount' => (int) $settings->get('sales.max_discount_percent', $branchId),
            'credit' => (bool) $settings->get('sales.allow_credit', $branchId),
        ];
    }

    /**
     * Ce que ce client peut acheter ici, chacune à son meilleur prix (avec le code promo donné), par durée.
     *
     * @return array<string, PriceQuote>
     */
    private function quotes(Offers $offers, int $branchId): array
    {
        $out = [];
        foreach ($offers->quotesFor($branchId, $this->personId, app()->getLocale(), $this->promoCode !== '' ? $this->promoCode : null) as $quote) {
            $out[$quote->offer->publicId] = $quote;
        }

        return $out;
    }

    /** Retire des lignes une offre que ce client ne peut pas acheter (réservée à une convention). */
    private function dropUnavailable(Offers $offers, BranchContext $context): void
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return;
        }
        $quotes = $this->quotes($offers, $branchId);
        foreach ($this->lines as $i => $line) {
            if ($line['offer'] !== '' && ! isset($quotes[$line['offer']])) {
                $this->lines[$i]['offer'] = '';
            }
        }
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
