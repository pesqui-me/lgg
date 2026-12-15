<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Actions\ArchiveOffer;
use App\Modules\Catalog\Actions\CancelPriceSchedule;
use App\Modules\Catalog\Actions\ChangeOfferPrices;
use App\Modules\Catalog\Actions\PublishOffer;
use App\Modules\Catalog\Actions\RemoveOfferRate;
use App\Modules\Catalog\Actions\RestoreOffer;
use App\Modules\Catalog\Actions\SaveOfferRate;
use App\Modules\Catalog\Data\PriceChangeInput;
use App\Modules\Catalog\Data\RateInput;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Queries\BestPrice;
use App\Modules\Catalog\Queries\BranchToday;
use App\Modules\Catalog\Queries\OfferFigures;
use App\Modules\Catalog\Queries\OfferSheet;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientEligibility;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * La page d'une offre : chiffres, prix (et changement daté), règles, historique, archivage.
 * La direction agit ; le gérant consulte les prix de sa succursale.
 */
#[Layout('layouts::admin')]
final class OfferPage extends Component
{
    public const array TABS = ['prix', 'regles', 'vitrine', 'historique'];

    /** Arrondi du recalcul « mêmes remises », en unités mineures (100 F, 1 €). */
    private const int ROUNDING = 100;

    public string $offerId = '';

    #[Url(as: 'onglet', except: 'prix')]
    public string $tab = 'prix';

    public string $notice = '';

    public string $error = '';

    public bool $drawer = false;

    /** @var list<int> Succursales où le prix change. */
    public array $changeBranches = [];

    /** @var array<string, string> Durée (identifiant public) => nouveau montant saisi. */
    public array $changePrices = [];

    /** @var array<string, string> Ce que le tiroir a proposé, pour ne pas écraser une saisie. */
    public array $prefill = [];

    public string $when = 'date';

    public string $from = '';

    public string $changeError = '';

    /** Tiroir d'un tarif réservé ouvert. */
    public bool $rateDrawer = false;

    /** Le tarif modifié ; vide pour en ajouter un. */
    public string $rateId = '';

    public string $rateAudience = 'convention';

    public string $rateConvention = '';

    public string $rateProof = '';

    public string $rateName = '';

    /** @var array<string, string> Durée (identifiant public) => prix réservé saisi. */
    public array $ratePrices = [];

    public string $rateError = '';

    public function mount(string $offer): void
    {
        abort_unless(Gate::any(['catalog.manage_offers', 'catalog.view']), 403);
        $model = Offer::withTrashed()->where('public_id', $offer)->firstOrFail();
        // Qui consulte seulement ne voit que ce qui se vend.
        abort_if(! Gate::allows('catalog.manage_offers') && ($model->trashed() || $model->isDraft()), 404);

        $this->offerId = $model->public_id;
        $this->notice = (string) session()->pull('catalog.notice', '');
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'prix';
        }
    }

    public function showTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'prix';
    }

    public function openChange(BranchToday $today, BranchContext $context): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $offer = $this->offer();
        if ($offer->trashed()) {
            return;
        }
        $this->changeBranches = $this->soldBranches($offer, $context);
        $this->changePrices = [];
        $this->prefill = [];
        $this->fillPrices($offer, $context);
        $this->when = 'date';
        $first = $this->changeBranches[0] ?? null;
        $this->from = CarbonImmutable::parse($today->day($first))->addMonthNoOverflow()->startOfMonth()->toDateString();
        $this->changeError = '';
        $this->drawer = $this->changeBranches !== [];
    }

    public function closeChange(): void
    {
        $this->drawer = false;
        $this->changeError = '';
    }

    public function toggleChangeBranch(int $branchId, BranchContext $context): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $offer = $this->offer();
        if (! in_array($branchId, $this->soldBranches($offer, $context), true)) {
            return;
        }
        if (in_array($branchId, $this->changeBranches, true)) {
            if (count($this->changeBranches) === 1) {
                return;
            }
            $this->changeBranches = array_values(array_diff($this->changeBranches, [$branchId]));
        } else {
            $this->changeBranches[] = $branchId;
            sort($this->changeBranches);
        }
        $this->fillPrices($offer, $context);
    }

    /**
     * Les autres durées suivent la première avec les mêmes remises : même rapport au prix actuel.
     */
    public function recalc(BranchContext $context): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $current = $this->currentPrices($this->offer(), $context);
        $firstId = array_key_first($current);
        if ($firstId === null) {
            return;
        }
        $base = $current[$firstId];
        try {
            $wanted = Money::fromDecimal(trim($this->changePrices[$firstId] ?? ''), $base->currency);
        } catch (InvalidArgumentException) {
            return;
        }
        if ($base->isZero() || $wanted->isNegative()) {
            return;
        }
        foreach ($current as $publicId => $price) {
            if ($publicId === $firstId) {
                continue;
            }
            $scaled = intdiv($price->amountMinor * $wanted->amountMinor * 2 + $base->amountMinor * self::ROUNDING, $base->amountMinor * self::ROUNDING * 2) * self::ROUNDING;
            $this->changePrices[$publicId] = Money::of($scaled, $price->currency)->toDecimalString();
        }
    }

    public function applyChange(ChangeOfferPrices $change): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->changeError = '';
        $offer = $this->offer();
        $from = $this->when === 'date' ? $this->from : null;
        try {
            $change->handle($offer, new PriceChangeInput($this->changeBranches, $this->changePrices, $from), $this->actorId());
        } catch (InvalidOffer $e) {
            $this->changeError = $e->getMessage();

            return;
        }
        $this->drawer = false;
        $this->error = '';
        $this->notice = $from !== null
            ? Translate::text('catalog::catalog.drawer.done_date', ['date' => OfferTerms::longDay($from)])
            : Translate::text('catalog::catalog.drawer.done_now');
    }

    public function openRate(?string $publicId = null): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $offer = $this->offer();
        if ($offer->trashed() || $offer->kind === OfferKind::Trial) {
            return;
        }
        $rate = $publicId !== null ? $offer->rates()->where('public_id', $publicId)->first() : null;
        if ($publicId !== null && $rate === null) {
            return;
        }
        $eligibility = app(ClientEligibility::class);
        $taken = $offer->rates()->where('audience', RateAudience::Convention->value)->pluck('convention_id')->all();
        $free = array_values(array_diff(array_keys($eligibility->conventions()), $taken));

        $this->rateId = $rate !== null ? $rate->public_id : '';
        $this->rateAudience = $rate !== null ? $rate->audience->value : ($free === [] ? RateAudience::Proof->value : RateAudience::Convention->value);
        $this->rateConvention = $rate !== null ? (string) ($rate->convention_id ?? '') : (string) ($free[0] ?? '');
        $this->rateProof = $rate !== null ? (string) $rate->proof_kind : (string) array_key_first($eligibility->proofKinds());
        $this->rateName = $rate !== null ? $rate->name->in((string) config('app.locale')) : '';
        $this->ratePrices = [];
        foreach (app(OfferSheet::class)->rateRows($offer, $rate, [], app()->getLocale()) as $row) {
            $this->ratePrices[$row['publicId']] = $row['amount'];
        }
        $this->rateError = '';
        $this->rateDrawer = true;
    }

    public function closeRate(): void
    {
        $this->rateDrawer = false;
        $this->rateError = '';
    }

    public function saveRate(SaveOfferRate $save, BestPrice $best): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->rateError = '';
        $audience = RateAudience::tryFrom($this->rateAudience) ?? RateAudience::Convention;
        try {
            $rate = $save->handle($this->offer(), new RateInput(
                $audience,
                $audience === RateAudience::Convention && ctype_digit($this->rateConvention) ? (int) $this->rateConvention : null,
                $audience === RateAudience::Proof ? $this->rateProof : null,
                $audience === RateAudience::Proof ? [(string) config('app.locale') => $this->rateName] : [],
                $this->ratePrices,
                $this->rateId !== '' ? $this->rateId : null,
            ), $this->actorId());
        } catch (InvalidOffer $e) {
            $this->rateError = $e->getMessage();

            return;
        }
        $this->rateDrawer = false;
        $this->notice = Translate::text($this->rateId !== '' ? 'catalog::catalog.rates.saved' : 'catalog::catalog.rates.added', [
            'name' => $best->label($rate, $best->conventionNames()),
        ]);
    }

    public function removeRate(string $publicId, RemoveOfferRate $remove, BestPrice $best): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $rate = OfferRate::query()->where('offer_id', $this->offer()->id)->where('public_id', $publicId)->first();
        if ($rate === null) {
            return;
        }
        $remove->handle($rate, $this->actorId());
        $this->notice = Translate::text('catalog::catalog.rates.removed', ['name' => $best->label($rate, $best->conventionNames())]);
    }

    public function cancelSchedule(CancelPriceSchedule $cancel): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $cancel->handle($this->offer(), $this->actorId());
        $this->notice = Translate::text('catalog::catalog.page.schedule_cancelled');
    }

    public function archive(ArchiveOffer $archive): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $offer = $this->offer();
        $archive->handle($offer, $this->actorId());
        $this->notice = Translate::text('catalog::catalog.page.archived_notice', ['name' => $offer->name->in()]);
    }

    public function restore(RestoreOffer $restore): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $offer = $this->offer();
        $restore->handle($offer, $this->actorId());
        $this->notice = Translate::text('catalog::catalog.list.restored', ['name' => $offer->name->in()]);
    }

    public function publish(PublishOffer $publish): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $offer = $this->offer();
        try {
            $publish->handle($offer, $this->actorId());
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->error = '';
        $this->notice = Translate::text('catalog::catalog.list.published', ['name' => $offer->name->in()]);
    }

    public function render(OfferSheet $sheet, BranchContext $context, Branches $branches, OfferFigures $figures, BranchToday $today, Settings $settings): View
    {
        $offer = $this->offer();
        $locale = app()->getLocale();
        $canManage = Gate::allows('catalog.manage_offers');
        $visible = $canManage ? $branches->activeIds() : ($context->id() !== null ? [$context->id()] : []);

        return view('catalog::livewire.offer-page', [
            ...$sheet->handle($offer, $visible, $locale),
            'canManage' => $canManage,
            'change' => $this->drawer ? $this->drawerData($offer, $sheet, $context, $branches, $figures, $today, $locale) : null,
            'rateForm' => $this->rateDrawer ? $this->rateData($offer, $sheet, $branches, (string) $settings->get('organization.currency'), $locale) : null,
            'canRate' => $canManage && ! $offer->trashed() && $offer->kind !== OfferKind::Trial,
        ])->title($offer->name->in($locale));
    }

    /**
     * @return array<string, mixed>
     */
    private function rateData(Offer $offer, OfferSheet $sheet, Branches $branches, string $currency, string $locale): array
    {
        $eligibility = app(ClientEligibility::class);
        $rows = [];
        foreach ($sheet->rateRows($offer, null, $branches->activeIds(), $locale) as $row) {
            $typed = trim($this->ratePrices[$row['publicId']] ?? '');
            $state = 'empty';
            if ($typed !== '' && $row['publicMin'] !== null) {
                try {
                    $state = Money::fromDecimal($typed, $currency)->amountMinor < $row['publicMin'] ? 'lower' : 'dearer';
                } catch (InvalidArgumentException) {
                    $state = 'invalid';
                }
            }
            $rows[] = $row + ['state' => $state];
        }
        $taken = $offer->rates->reject(fn (OfferRate $r): bool => $r->public_id === $this->rateId);

        return [
            'editing' => $this->rateId !== '',
            'rows' => $rows,
            'conventions' => array_filter($eligibility->conventions(), fn (int $id): bool => ! $taken->contains(fn (OfferRate $r): bool => $r->convention_id === $id), ARRAY_FILTER_USE_KEY),
            'proofs' => $eligibility->proofKinds(),
            'symbol' => trim((string) preg_replace('/[\d\s\x{00a0}\x{202f},.]+/u', ' ', Money::of(0, $currency)->format($locale))),
            'canConfigure' => Gate::allows('clients.configure'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function drawerData(Offer $offer, OfferSheet $sheet, BranchContext $context, Branches $branches, OfferFigures $figures, BranchToday $today, string $locale): array
    {
        $names = $branches->names();
        $sold = $this->soldBranches($offer, $context);
        $rows = $sheet->changeRows($offer, $this->changeBranches);
        $first = $this->changeBranches[0] ?? null;
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.drawer.'.$key, $replace, $locale);
        $c = fn (string $key, int $count, array $replace = []): string => trans_choice('catalog::catalog.drawer.'.$key, $count, ['count' => $count] + $replace, $locale);

        $view = [];
        foreach ($rows as $row) {
            $old = $first !== null && isset($row['prices'][$first]) ? Money::of($row['prices'][$first], $row['currency']) : null;
            $others = [];
            foreach ($row['prices'] as $branchId => $minor) {
                if ($branchId !== $first && ($old === null || $minor !== $old->amountMinor)) {
                    $others[] = Money::of($minor, $row['currency'])->format($locale).' ('.($names[$branchId] ?? '#'.$branchId).')';
                }
            }
            $new = null;
            try {
                $typed = trim($this->changePrices[$row['publicId']] ?? '');
                $new = $typed !== '' ? Money::fromDecimal($typed, $row['currency']) : null;
            } catch (InvalidArgumentException) {
                $new = null;
            }
            $view[] = [
                'publicId' => $row['publicId'],
                'label' => $row['label'],
                'today' => $old !== null
                    ? $t('today_price', ['price' => $old->format($locale).($others !== [] ? ' · '.implode(' · ', $others) : '')])
                    : '',
                'direction' => $new === null || $old === null || $new->equals($old) ? 'same' : ($new->greaterThan($old) ? 'up' : 'down'),
            ];
        }

        $branchNames = implode(', ', array_map(fn (int $id): string => $names[$id] ?? '#'.$id, $this->changeBranches));
        $usage = $figures->handle([$offer->id => $offer->public_id], $this->changeBranches)[$offer->public_id]['usage'];
        $impact = [];
        $impact[] = $usage->active > 0
            ? $c('impact_keep', $usage->active, ['branches' => $branchNames])
            : $t('impact_keep_none');

        $day = $today->day($first);
        $dateOk = $this->when === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) === 1 && $this->from > $day;
        if ($this->when === 'date') {
            if ($dateOk && app()->bound(OfferHolders::class)) {
                $codes = OfferDuration::withTrashed()->where('offer_id', $offer->id)->pluck('code')->all();
                $renewing = app(OfferHolders::class)->endingBetween(array_values($codes), $day, CarbonImmutable::parse($this->from)->subDay()->toDateString(), $this->changeBranches);
                if ($renewing > 0) {
                    $impact[] = $c('impact_renew', $renewing, ['date' => OfferTerms::longDay($this->from, $locale)]);
                }
            }
            if ($dateOk) {
                $impact[] = $t('impact_announce', ['date' => OfferTerms::longDay($this->from, $locale)]);
            }
        } else {
            $impact[] = $t('impact_now');
            $pending = OfferPrice::query()->withoutGlobalScope('branch')->where('offer_id', $offer->id)
                ->whereIn('branch_id', $this->changeBranches)->whereNotNull('next_from')->whereDate('next_from', '>', $day)->min('next_from');
            if (is_string($pending)) {
                $impact[] = $t('impact_now_pending', ['date' => OfferTerms::longDay(CarbonImmutable::parse($pending)->toDateString(), $locale)]);
            }
        }

        $daysAhead = $dateOk ? (int) CarbonImmutable::parse($day)->diffInDays(CarbonImmutable::parse($this->from)) : null;

        return [
            'branches' => array_map(fn (int $id): array => ['id' => $id, 'name' => $names[$id] ?? '#'.$id, 'on' => in_array($id, $this->changeBranches, true)], $sold),
            'rows' => $view,
            'symbol' => $rows !== [] ? trim((string) preg_replace('/[\d\s\x{00a0}\x{202f},.]+/u', ' ', Money::of(0, $rows[0]['currency'])->format($locale))) : '',
            'firstLabel' => $view[0]['label'] ?? '',
            'canRecalc' => count($view) > 1,
            'impact' => $impact,
            'minDate' => CarbonImmutable::parse($day)->addDay()->toDateString(),
            'maxDate' => CarbonImmutable::parse($day)->addDays(ChangeOfferPrices::MAX_DAYS_AHEAD)->toDateString(),
            'inDays' => match (true) {
                $daysAhead === null => '',
                $daysAhead === 1 => $t('tomorrow'),
                default => $c('in_days', $daysAhead),
            },
            'confirm' => $this->when === 'date'
                ? $t('confirm_date', ['date' => $dateOk ? OfferTerms::longDay($this->from, $locale) : '…'])
                : $t('confirm_now'),
        ];
    }

    private function offer(): Offer
    {
        return Offer::withTrashed()->where('public_id', $this->offerId)->firstOrFail();
    }

    /**
     * Les succursales où l'offre a un prix.
     *
     * @return list<int>
     */
    private function soldBranches(Offer $offer, BranchContext $context): array
    {
        $ids = $context->consolidated(fn (): array => OfferPrice::query()->where('offer_id', $offer->id)->distinct()->orderBy('branch_id')->pluck('branch_id')->all());

        return array_values(array_map(intval(...), $ids));
    }

    /**
     * Le prix du jour de chaque durée dans la première succursale choisie.
     *
     * @return array<string, Money>
     */
    private function currentPrices(Offer $offer, BranchContext $context): array
    {
        $first = $this->changeBranches[0] ?? null;
        $prices = [];
        foreach (app(OfferSheet::class)->changeRows($offer, $this->changeBranches) as $row) {
            if ($first !== null && isset($row['prices'][$first])) {
                $prices[$row['publicId']] = Money::of($row['prices'][$first], $row['currency']);
            }
        }

        return $prices;
    }

    /**
     * Propose le prix du jour dans chaque champ, sans écraser ce qui a déjà été tapé.
     */
    private function fillPrices(Offer $offer, BranchContext $context): void
    {
        $prefill = [];
        foreach ($this->currentPrices($offer, $context) as $publicId => $price) {
            $prefill[$publicId] = $price->toDecimalString();
        }
        $prices = [];
        foreach ($prefill as $publicId => $value) {
            $typed = $this->changePrices[$publicId] ?? null;
            $prices[$publicId] = $typed === null || $typed === ($this->prefill[$publicId] ?? null) ? $value : $typed;
        }
        $this->prefill = $prefill;
        $this->changePrices = $prices;
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
