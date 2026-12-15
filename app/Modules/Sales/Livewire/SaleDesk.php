<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\RegistrationFee;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\DeskCatalog;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientStatuses;
use App\Support\Money\Money;
use App\Support\Offers\HolderStanding;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Caisse : le client, ses offres en tuiles (chacune à son meilleur prix et avec la raison), puis
 * le ticket : début, remise accueil, code promo, moyen de paiement, « Encaisser ».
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

    /**
     * Chaque ligne du ticket : l'offre, et son début. « follow » : l'abonnement commence à la suite
     * de ce que le client a déjà payé (le choix par défaut) ; sinon le jour choisi dans startsOn.
     *
     * @var list<array{offer: string, startsOn: string, follow: bool}>
     */
    public array $lines = [];

    /** La ligne du ticket que les tuiles remplissent. */
    public int $active = 0;

    /** L'offre (tuile) ouverte pour la ligne en cours : ses durées s'affichent. */
    public string $picked = '';

    /** Recherche ou code scanné (« CARNET-10 »). */
    public string $offerSearch = '';

    public string $scanMessage = '';

    /** Remise accueil, en pour cent du sous-total. */
    public string $discountPercent = '';

    public string $discountReason = '';

    /** Plusieurs moyens de paiement ou un paiement partiel. */
    public bool $splitPay = false;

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

    /** L'accueil ne compte pas les frais d'inscription (client déjà inscrit dans l'ancien système). */
    public bool $skipFee = false;

    /** Offert en entier (direction) : vente à 0 F, avec un motif, sans paiement. */
    public bool $gift = false;

    /** La vente enregistrée : le ticket passe en « Encaissé ». */
    public string $sold = '';

    public function mount(Clients $clients, Offers $offers, BranchContext $context, BranchClock $clock): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        if ($this->clientRef !== '') {
            $this->personId = $clients->find($this->clientRef)?->id;
        }
        $offer = '';
        $branchId = $context->id();
        if ($this->offerCode !== '' && $branchId !== null) {
            $found = $offers->findByCode($this->offerCode, $branchId)->publicId ?? '';
            // Une offre réservée à une convention ne se propose qu'à ses membres.
            $quote = $this->quotes($offers, $branchId)[$found] ?? null;
            if ($quote !== null) {
                $offer = $found;
                $this->picked = $quote->offer->offerPublicId;
            }
        }
        $this->lines = [self::line($offer, $clock->today($branchId))];
        $this->payments = [['method' => PaymentMethod::Cash->value, 'amount' => '', 'reference' => '']];
    }

    public function pickClient(string $publicId, Clients $clients, Offers $offers, BranchContext $context): void
    {
        $client = $clients->find($publicId);
        $this->personId = $client?->id;
        $this->clientRef = $client !== null ? $client->code : '';
        $this->clientSearch = '';
        $this->skipFee = false;
        $this->dropUnavailable($offers, $context);
    }

    public function clearClient(Offers $offers, BranchContext $context): void
    {
        $this->personId = null;
        $this->clientRef = '';
        $this->skipFee = false;
        $this->dropUnavailable($offers, $context);
    }

    /** Les frais d'inscription baissent le prix : comme une remise, seulement pour qui peut en faire. */
    public function toggleFee(): void
    {
        abort_unless(Gate::allows('sales.discount'), 403);
        $this->skipFee = ! $this->skipFee;
    }

    /**
     * « Offrir » : la direction donne la formule en entier, vente à 0 F (remplace l'ancien droit
     * ajouté sans vente). Le motif est demandé ; la vente reste dans les ventes.
     */
    public function toggleGift(): void
    {
        abort_unless(Gate::allows('sales.give'), 403);
        $this->gift = ! $this->gift;
        $this->discountPercent = '';
        $this->error = '';
    }

    /** Une tuile : ses durées s'ouvrent ; une offre à durée unique va directement au ticket. */
    public function pickOffer(string $offerPublicId, Offers $offers, BranchContext $context): void
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return;
        }
        $tile = $this->tile($offerPublicId, $offers, $branchId);
        if ($tile === null || $tile['off']) {
            return;
        }
        $this->picked = $offerPublicId;
        $this->scanMessage = '';
        $current = $this->lines[$this->active]['offer'] ?? '';
        $mine = array_column($tile['durations'], 'publicId');
        if (count($mine) === 1) {
            $this->setLineOffer($mine[0]);
        } elseif (! in_array($current, $mine, true)) {
            $this->setLineOffer('');
        }
    }

    public function pickDuration(string $publicId, Offers $offers, BranchContext $context): void
    {
        $branchId = $context->id();
        if ($branchId !== null && isset($this->quotes($offers, $branchId)[$publicId])) {
            $this->setLineOffer($publicId);
        }
    }

    /** Entrée dans la recherche : un code d'offre scanné ou tapé va directement au ticket. */
    public function scan(Offers $offers, BranchContext $context): void
    {
        $branchId = $context->id();
        $code = trim($this->offerSearch);
        if ($branchId === null || $code === '') {
            return;
        }
        $found = $offers->findByCode($code, $branchId);
        $quote = $found !== null ? ($this->quotes($offers, $branchId)[$found->publicId] ?? null) : null;
        if ($quote === null) {
            $this->scanMessage = __('sales::sales.desk.scan_unknown', ['code' => mb_strtoupper($code)]);

            return;
        }
        // Une offre fermée à ce client (découverte déjà faite) ne passe pas non plus par le scan.
        $tile = $this->tile($quote->offer->offerPublicId, $offers, $branchId);
        if ($tile !== null && $tile['off']) {
            $this->scanMessage = $quote->offer->name.' : '.($tile['badge']['text'] ?? '');

            return;
        }
        $this->picked = $quote->offer->offerPublicId;
        $this->setLineOffer($quote->offer->publicId);
        $this->offerSearch = '';
        $this->scanMessage = '';
    }

    public function editLine(int $index, Offers $offers, BranchContext $context): void
    {
        if (! isset($this->lines[$index])) {
            return;
        }
        $this->active = $index;
        $branchId = $context->id();
        $quote = $branchId !== null ? ($this->quotes($offers, $branchId)[$this->lines[$index]['offer']] ?? null) : null;
        $this->picked = $quote !== null ? $quote->offer->offerPublicId : '';
    }

    /** Un jour choisi (« Autre date », une date proposée) : la ligne ne suit plus l'abonnement en cours. */
    public function startOn(int $index, string $day): void
    {
        if (isset($this->lines[$index]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1) {
            $this->lines[$index]['startsOn'] = $day;
            $this->lines[$index]['follow'] = false;
        }
    }

    /** « Aujourd'hui » : la ligne commence le jour de la succursale, même si des jours se perdent. */
    public function startToday(int $index, BranchContext $context, BranchClock $clock): void
    {
        $this->startOn($index, $clock->today($context->id()));
    }

    /** « À la suite » : la ligne commence le lendemain de ce que le client a déjà payé. */
    public function startAfter(int $index): void
    {
        if (isset($this->lines[$index])) {
            $this->lines[$index]['follow'] = true;
        }
    }

    /** Le calendrier « Autre date » écrit directement dans la ligne. */
    public function updatedLines(mixed $value, string $key): void
    {
        if (preg_match('/^(\d+)\.startsOn$/', $key, $m) === 1 && isset($this->lines[(int) $m[1]])) {
            $this->lines[(int) $m[1]]['follow'] = false;
        }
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
        $this->lines[] = self::line('', $clock->today($context->id()));
        $this->active = count($this->lines) - 1;
        $this->picked = '';
    }

    public function removeLine(int $index, BranchContext $context, BranchClock $clock): void
    {
        $this->lines = array_values(array_filter($this->lines, fn (int $k): bool => $k !== $index, ARRAY_FILTER_USE_KEY));
        if ($this->lines === []) {
            $this->lines = [self::line('', $clock->today($context->id()))];
        }
        $this->active = min($this->active, count($this->lines) - 1);
        $this->picked = '';
    }

    public function pickMethod(string $method): void
    {
        if (PaymentMethod::tryFrom($method) !== null && in_array(PaymentMethod::from($method), PaymentMethod::desk(), true)) {
            $this->payments[0]['method'] = $method;
        }
    }

    public function toggleSplit(): void
    {
        $this->splitPay = ! $this->splitPay;
        if (! $this->splitPay) {
            $this->payments = [[...$this->payments[0], 'amount' => '']];
        }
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

    public function save(RecordSale $record, Offers $offers, BranchContext $context, Settings $settings): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        if ((trim($this->discountPercent) !== '' || $this->skipFee) && ! Gate::allows('sales.discount')) {
            abort(403);
        }
        abort_if($this->gift && ! Gate::allows('sales.give'), 403);
        $this->error = '';
        $branchId = $context->id();
        if ($branchId === null || $this->sold !== '') {
            return;
        }
        $personId = $this->personId;
        if ($personId === null) {
            $this->error = __('sales::sales.errors.unknown_client');

            return;
        }
        $totals = $this->totals($offers, $context, $settings);
        if ($totals === null) {
            return;
        }

        $today = app(BranchClock::class)->today($branchId);
        $plan = $this->plan($this->quotes($offers, $branchId), $this->standing($today), $today, $branchId);
        foreach ($plan as $i => $row) {
            if ($this->lines[$i]['offer'] !== '' && $row['start'] < $today) {
                $this->error = __('sales::sales.errors.start_in_past');

                return;
            }
        }

        try {
            $lines = [];
            foreach ($this->lines as $i => $line) {
                if ($line['offer'] === '') {
                    continue;
                }
                $lines[] = new SaleLineInput($line['offer'], CarbonImmutable::parse($plan[$i]['start']));
            }
            $currency = $totals['currency'];
            $payments = [];
            foreach ($this->gift ? [] : $this->payments as $i => $payment) {
                $amount = trim($payment['amount']);
                // Un seul moyen de paiement : sans montant saisi, il couvre tout le ticket.
                if ($amount === '' && ! $this->splitPay && $i === 0) {
                    $payments[] = new PaymentInput(PaymentMethod::from($payment['method']), $totals['total']->amountMinor, $payment['reference']);

                    continue;
                }
                if ($amount === '' || (! $this->splitPay && $i > 0)) {
                    continue;
                }
                $payments[] = new PaymentInput(
                    PaymentMethod::from($payment['method']),
                    Money::fromDecimal($amount, $currency)->amountMinor,
                    $payment['reference'],
                );
            }
            $id = auth()->id();
            $sale = $record->handle(new NewSale(
                $personId,
                $branchId,
                $lines,
                $payments,
                $totals['discount']->amountMinor,
                $this->discountReason,
                $this->note,
                $this->promoCode !== '' ? $this->promoCode : null,
                $this->skipFee && $totals['fee'] !== null,
                $this->gift,
            ), is_int($id) ? $id : null);
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();

            return;
        } catch (InvalidArgumentException) {
            $this->error = __('sales::sales.errors.amount_unreadable');

            return;
        }

        $this->sold = $sale->public_id;
    }

    /** Ticket suivant : on garde la succursale, on repart de zéro. */
    public function newSale(BranchContext $context, BranchClock $clock): void
    {
        $this->reset('clientRef', 'offerCode', 'personId', 'clientSearch', 'picked', 'offerSearch', 'scanMessage', 'discountPercent', 'discountReason', 'splitPay', 'note', 'promoCode', 'codeInput', 'codeMessage', 'codeOk', 'error', 'sold', 'active', 'skipFee', 'gift');
        $this->lines = [self::line('', $clock->today($context->id()))];
        $this->payments = [['method' => PaymentMethod::Cash->value, 'amount' => '', 'reference' => '']];
    }

    public function render(Clients $clients, Offers $offers, BranchContext $context, Settings $settings, DeskCatalog $catalog, BranchClock $clock, BranchCodes $codes): View
    {
        $branchId = $context->id();
        $locale = app()->getLocale();
        $term = trim($this->clientSearch);
        $quotes = $branchId !== null ? $this->quotes($offers, $branchId) : [];
        $client = $this->personId !== null ? $clients->findById($this->personId) : null;
        $today = $clock->today($branchId);
        $standing = $this->standing($today);
        $tiles = $catalog->tiles(array_values($quotes), $standing, $this->offerSearch, $locale);
        $status = $this->personId !== null && app()->bound(ClientStatuses::class)
            ? (app(ClientStatuses::class)->for([$this->personId], $branchId)[$this->personId] ?? null)
            : null;
        $sale = $this->sold !== '' ? Sale::query()->where('public_id', $this->sold)->first() : null;

        return view('sales::livewire.desk', [
            'branchId' => $branchId,
            'client' => $client,
            'status' => $status,
            'isNew' => $standing !== null && $standing->isNew,
            // Les notes « à savoir » du client (« reste 5 000 F à régler ») se lisent avant d'encaisser.
            'toKnow' => $this->personId !== null ? $clients->toKnow($this->personId) : [],
            // Une carte étudiant expirée se voit avant de vendre un tarif étudiant.
            'warnings' => $this->personId !== null ? $clients->documentWarnings($this->personId) : [],
            'matches' => $this->personId === null && mb_strlen($term) >= 2 ? $clients->search($term, 6) : [],
            'hasOffers' => $quotes !== [],
            'tiles' => $tiles,
            'pickedTile' => collect($tiles)->firstWhere('offer', $this->picked),
            'ticket' => $this->ticket($quotes, $standing, $today, $branchId, $locale),
            'standing' => $standing,
            'today' => $today,
            'clientUrl' => $client !== null ? route('clients.show', $client->publicId) : null,
            'methods' => PaymentMethod::desk(),
            'totals' => $this->totals($offers, $context, $settings, $quotes),
            'canDiscount' => Gate::allows('sales.discount'),
            'canGive' => Gate::allows('sales.give'),
            'sale' => $sale,
            'saleRef' => $sale !== null ? $sale->reference($codes->code($sale->branch_id)) : '',
            'locale' => $locale,
        ]);
    }

    /**
     * Les lignes du ticket : ce qui est vendu, sur quelle période, et pourquoi ce prix ; et, pour
     * choisir le début, ce que chaque choix coûte au client (jours perdus, jours non couverts).
     *
     * @param  array<string, PriceQuote>  $quotes
     * @return list<array{index: int, quote: PriceQuote|null, active: bool, period: string, start: string, startsOn: string, today: bool, after: string|null, afterOn: bool, custom: bool, dated: bool, end: string|null, lost: int, lostToday: int, gap: array{0: string, 1: string}|null, max: string|null}>
     */
    private function ticket(array $quotes, ?HolderStanding $standing, string $today, ?int $branchId, string $locale): array
    {
        $plan = $branchId !== null ? $this->plan($quotes, $standing, $today, $branchId) : [];
        $rows = [];
        foreach ($this->lines as $i => $line) {
            $quote = $quotes[$line['offer']] ?? null;
            $row = $plan[$i] ?? ['start' => $line['startsOn'], 'after' => null, 'end' => null, 'lost' => 0, 'lostToday' => 0, 'gap' => null, 'max' => null];
            $afterOn = $row['after'] !== null && $row['start'] === $row['after'];
            $rows[] = [
                'index' => $i,
                'quote' => $quote,
                'active' => $i === $this->active,
                'period' => $quote !== null ? $this->period($quote, $row['start'], $today, $locale) : '',
                'start' => $row['start'],
                'startsOn' => $line['startsOn'],
                'today' => ! $afterOn && $row['start'] === $today,
                'after' => $row['after'],
                'afterOn' => $afterOn,
                'custom' => ! $afterOn && $row['start'] !== $today,
                'dated' => $quote !== null && $quote->offer->kind !== OfferKind::Single,
                'end' => $row['end'],
                'lost' => $row['lost'],
                'lostToday' => $row['lostToday'],
                'gap' => $row['gap'],
                'max' => $row['max'],
            ];
        }

        return $rows;
    }

    /**
     * Le début de chaque ligne. Un abonnement s'enchaîne par défaut sur ce que le client a déjà payé,
     * et sur les abonnements des lignes précédentes du même ticket ; un début choisi reste tel quel.
     * Pour chaque ligne : les jours déjà payés qu'elle chevauche (perdus) et le trou avant elle.
     *
     * @param  array<string, PriceQuote>  $quotes
     * @return array<int, array{start: string, after: string|null, end: string|null, lost: int, lostToday: int, gap: array{0: string, 1: string}|null, max: string}>
     */
    private function plan(array $quotes, ?HolderStanding $standing, string $today, int $branchId): array
    {
        $entitlements = app(Entitlements::class);
        $coverage = new HolderStanding(coveredUntil: $standing?->coveredUntil, coverage: $standing->coverage ?? []);
        $window = CarbonImmutable::parse($today)->addDays($entitlements->presaleDays($branchId))->toDateString();
        $plan = [];
        foreach ($this->lines as $i => $line) {
            $quote = $quotes[$line['offer']] ?? null;
            $membership = $quote !== null && $quote->offer->kind === OfferKind::Membership;
            $after = $membership ? $coverage->nextStart($today) : null;
            $start = $line['follow'] && $after !== null ? $after : $line['startsOn'];
            $end = $quote !== null && $quote->offer->kind !== OfferKind::Single
                ? $entitlements->lastDay(CarbonImmutable::parse($start), $quote->offer->kind, $quote->offer->durationValue, $quote->offer->durationUnit)?->toDateString()
                : null;
            $plan[$i] = [
                'start' => $start,
                'after' => $after,
                'end' => $end,
                'lost' => $membership ? $coverage->overlapFrom($start) : 0,
                'lostToday' => $membership ? $coverage->overlapFrom($today) : 0,
                'gap' => $membership && $start > $today ? $coverage->gapBefore($start, $today) : null,
                'max' => $after !== null && $after > $window ? $after : $window,
            ];
            // Un deuxième abonnement dans le même ticket s'enchaîne sur le premier.
            if ($membership && $end !== null) {
                $periods = $coverage->coverage;
                $periods[] = [$start, $end];
                usort($periods, fn (array $a, array $b): int => strcmp($a[0], $b[0]));
                $coverage = new HolderStanding(coveredUntil: max($coverage->coveredUntil ?? $end, $end), coverage: self::merge($periods));
            }
        }

        return $plan;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $periods  dans l'ordre des débuts
     * @return list<array{0: string, 1: string}>
     */
    private static function merge(array $periods): array
    {
        $merged = [];
        foreach ($periods as [$from, $to]) {
            $last = array_key_last($merged);
            if ($last !== null && $from <= CarbonImmutable::parse($merged[$last][1])->addDay()->toDateString()) {
                $merged[$last][1] = max($merged[$last][1], $to);
            } else {
                $merged[] = [$from, $to];
            }
        }

        return $merged;
    }

    /**
     * @return array{offer: string, startsOn: string, follow: bool}
     */
    private static function line(string $offer, string $today): array
    {
        return ['offer' => $offer, 'startsOn' => $today, 'follow' => true];
    }

    /** « Du 15 déc. au 14 janv. », « Du 15 déc. au 14 mars · 10 séances », « Entrée aujourd'hui ». */
    private function period(PriceQuote $quote, string $startsOn, string $today, string $locale): string
    {
        $offer = $quote->offer;
        $start = CarbonImmutable::parse($startsOn);
        $year = CarbonImmutable::parse($today)->year;
        $day = fn (CarbonImmutable $d, bool $withYear): string => $d->settings(['locale' => $locale])->isoFormat($withYear ? 'D MMM YYYY' : 'D MMM');
        if ($offer->kind === OfferKind::Single) {
            return $startsOn === $today ? __('sales::sales.desk.entry_today') : __('sales::sales.desk.entry_on', ['day' => $day($start, $start->year !== $year)]);
        }
        $end = app(Entitlements::class)->lastDay($start, $offer->kind, $offer->durationValue, $offer->durationUnit);
        // L'année se dit une fois, à la fin : « du 10 déc. au 9 janv. 2027 », « du 10 janv. au 9 févr. 2027 ».
        $text = $end === null
            ? __('sales::sales.desk.period_open', ['from' => $day($start, $start->year !== $year)])
            : __('sales::sales.desk.period', [
                'from' => $day($start, $start->year !== $year && $start->year !== $end->year),
                'to' => $day($end, $end->year !== $year),
            ]);

        return $offer->kind === OfferKind::Pass && $offer->durationLabel !== '' ? $text.' · '.$offer->durationLabel : $text;
    }

    private function standing(string $today): ?HolderStanding
    {
        if ($this->personId === null || ! app()->bound(OfferHolders::class)) {
            return null;
        }

        return app(OfferHolders::class)->standing($this->personId, $today);
    }

    private function setLineOffer(string $publicId): void
    {
        if (! isset($this->lines[$this->active])) {
            return;
        }
        $this->lines[$this->active]['offer'] = $publicId;
    }

    /**
     * @return array{off: bool, badge: array{text: string, tone: string}|null, durations: list<array{publicId: string}>}|null
     */
    private function tile(string $offerPublicId, Offers $offers, int $branchId): ?array
    {
        $tiles = app(DeskCatalog::class)->tiles(array_values($this->quotes($offers, $branchId)), $this->standing(app(BranchClock::class)->today($branchId)), '', app()->getLocale());
        foreach ($tiles as $tile) {
            if ($tile['offer'] === $offerPublicId) {
                return $tile;
            }
        }

        return null;
    }

    /**
     * @param  array<string, PriceQuote>|null  $quotes
     * @return array{currency: string, list: Money, reduced: Money, subtotal: Money, discount: Money, percent: int, total: Money, paid: Money, rest: Money, maxDiscount: int, credit: bool, tooHigh: bool, fee: RegistrationFee|null, feeDue: Money}|null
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
        $picked = [];
        foreach ($this->lines as $line) {
            $quote = $quotes[$line['offer']] ?? null;
            $list += $quote !== null ? $quote->offer->price->amountMinor : 0;
            $subtotal += $quote !== null ? $quote->price->amountMinor : 0;
            if ($quote !== null) {
                $picked[] = $quote;
            }
        }
        $max = (int) $settings->get('sales.max_discount_percent', $branchId);
        // Offert (direction) : toute la formule, hors plafond de l'accueil.
        $percent = $this->gift ? 100 : (int) preg_replace('/\D/', '', $this->discountPercent);
        $tooHigh = ! $this->gift && $percent > $max;
        // La remise se calcule sur les offres ; au-delà du plafond, la vente sera refusée.
        $discount = $percent > 0 ? min($subtotal, Money::of($subtotal, $currency)->percentage(min($percent, 100) * 100)->amountMinor) : 0;
        // Un nouveau client qui prend un abonnement ou un carnet paie les frais d'inscription, à part.
        $standing = $picked !== [] ? $this->standing(app(BranchClock::class)->today($branchId)) : null;
        $fee = $standing !== null && $standing->isNew ? $offers->registrationFee($branchId, $picked, app()->getLocale()) : null;
        $feeDue = $fee !== null && ! $this->skipFee && ! $this->gift ? $fee->due()->amountMinor : 0;
        $subtotal += $feeDue;
        $total = max(0, $subtotal - $discount);
        $paid = $this->splitPay || trim($this->payments[0]['amount'] ?? '') !== '' ? $this->paidMinor($currency) : $total;

        return [
            'currency' => $currency,
            'list' => Money::of($list, $currency),
            'reduced' => Money::of($list - $subtotal, $currency),
            'subtotal' => Money::of($subtotal, $currency),
            'discount' => Money::of($discount, $currency),
            'percent' => $percent,
            'total' => Money::of($total, $currency),
            'paid' => Money::of($paid, $currency),
            'rest' => Money::of($total - $paid, $currency),
            'maxDiscount' => $max,
            'credit' => (bool) $settings->get('sales.allow_credit', $branchId),
            'tooHigh' => $tooHigh,
            'fee' => $fee,
            'feeDue' => Money::of($feeDue, $currency),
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
        if ($this->picked !== '' && ! in_array($this->picked, array_map(fn (PriceQuote $q): string => $q->offer->offerPublicId, $quotes), true)) {
            $this->picked = '';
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
        foreach ($this->payments as $i => $payment) {
            if (! $this->splitPay && $i > 0) {
                continue;
            }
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
