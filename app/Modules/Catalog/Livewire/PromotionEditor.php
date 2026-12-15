<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Actions\SavePromotion;
use App\Modules\Catalog\Actions\StopPromotion;
use App\Modules\Catalog\Data\PromotionInput;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Enums\PromotionState;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Presenters\PromotionTerms;
use App\Modules\Catalog\Queries\BranchToday;
use App\Modules\Catalog\Queries\PromotionBoard;
use App\Modules\Catalog\Queries\PromotionPreview;
use App\Modules\Catalog\Queries\RegistrationFees;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Créer, modifier ou arrêter une promotion, avec à côté ce que voit le client et l'exemple
 * « jamais de cumul ». Réservé à la direction : l'accueil voit le prix barré sans rien régler.
 */
#[Layout('layouts::admin')]
final class PromotionEditor extends Component
{
    /** La promotion ouverte ; vide pour en créer une. */
    #[Locked]
    public string $promotionId = '';

    /** Offre déjà choisie, depuis sa page (« Nouvelle promotion »). */
    #[Url(as: 'offre')]
    public string $fromOffer = '';

    public string $name = '';

    /** @var list<string> identifiants publics des durées choisies */
    public array $durations = [];

    public string $discount = 'percent';

    public string $value = '';

    public string $from = '';

    public string $to = '';

    public string $who = 'all';

    /** @var list<int> */
    public array $branches = [];

    public bool $atDesk = true;

    public bool $onSite = true;

    public bool $codeOn = false;

    public string $code = '';

    public bool $limitOn = false;

    public string $limit = '';

    /** La promotion offre aussi les frais d'inscription. */
    public bool $waivesFee = false;

    public string $error = '';

    public string $errorField = '';

    /** Juste enregistrée : on montre le récapitulatif. */
    public bool $done = false;

    public function mount(BranchToday $today, Branches $branches, ?OfferPromotion $promotion = null): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $day = CarbonImmutable::parse($today->day());

        if ($promotion === null || ! $promotion->exists) {
            $this->from = $day->toDateString();
            $this->to = $day->addDays(13)->toDateString();
            $this->branches = $branches->activeIds();
            if ($this->fromOffer !== '') {
                $offer = Offer::query()->where('public_id', $this->fromOffer)->with('durations')->first();
                $this->durations = $offer !== null ? array_values($offer->durations->pluck('public_id')->all()) : [];
            }

            return;
        }

        $this->promotionId = $promotion->public_id;
        $this->name = $promotion->name->in((string) config('app.locale'));
        // Une offre archivée depuis ne se propose plus : elle quitte la promotion à l'enregistrement.
        $this->durations = array_values($promotion->durations()->with('offer')->get()
            ->filter(fn (OfferDuration $d): bool => ! $d->offer->trashed())
            ->pluck('public_id')->all());
        $this->discount = $promotion->discount_kind->value;
        $this->value = $promotion->discount_kind === PromotionDiscount::Percent ? (string) $promotion->percent : (string) $promotion->amount()?->toDecimalString();
        $this->from = $promotion->starts_on->toDateString();
        $this->to = $promotion->ends_on->toDateString();
        $this->who = $promotion->audience->value;
        $this->branches = $promotion->load('branches')->branchIds();
        $this->atDesk = $promotion->at_desk;
        $this->onSite = $promotion->on_site;
        $this->codeOn = $promotion->code !== null;
        $this->code = (string) $promotion->code;
        $this->limitOn = $promotion->max_uses !== null;
        $this->limit = $promotion->max_uses !== null ? (string) $promotion->max_uses : '';
        $this->waivesFee = $promotion->waives_fee;
    }

    public function toggle(string $publicId): void
    {
        $this->durations = in_array($publicId, $this->durations, true)
            ? array_values(array_diff($this->durations, [$publicId]))
            : [...$this->durations, $publicId];
        $this->clearError('durations');
    }

    /** Toutes les durées d'une offre, ou aucune si elles y sont déjà toutes. */
    public function toggleOffer(string $offerPublicId): void
    {
        $offer = Offer::query()->where('public_id', $offerPublicId)->with('durations')->first();
        if ($offer === null) {
            return;
        }
        $ids = array_values($offer->durations->pluck('public_id')->all());
        $this->durations = array_diff($ids, $this->durations) === []
            ? array_values(array_diff($this->durations, $ids))
            : array_values(array_unique([...$this->durations, ...$ids]));
        $this->clearError('durations');
    }

    public function pickDiscount(string $kind): void
    {
        if ($kind !== $this->discount && PromotionDiscount::tryFrom($kind) !== null) {
            $this->discount = $kind;
            $this->value = '';
            $this->clearError('value');
        }
    }

    public function pickWho(string $who): void
    {
        $this->who = PromotionAudience::tryFrom($who)->value ?? 'all';
    }

    public function toggleBranch(int $branchId): void
    {
        $this->branches = in_array($branchId, $this->branches, true)
            ? array_values(array_diff($this->branches, [$branchId]))
            : [...$this->branches, $branchId];
        sort($this->branches);
        $this->clearError('branches');
    }

    public function save(SavePromotion $save): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->reset('error', 'errorField');
        $promotion = $this->promotion();
        try {
            $saved = $save->handle(new PromotionInput(
                [(string) config('app.locale') => $this->name],
                $this->durations,
                PromotionDiscount::from($this->discount),
                $this->value,
                $this->from,
                $this->to,
                PromotionAudience::from($this->who),
                $this->branches,
                $this->atDesk,
                $this->onSite,
                $this->codeOn ? $this->code : null,
                $this->limitOn ? ((int) preg_replace('/\D/', '', $this->limit) ?: 0) : null,
                $this->waivesFee,
            ), $promotion, $this->actorId());
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();
            $this->errorField = $e->field;

            return;
        }

        $this->promotionId = $saved->public_id;
        $this->code = (string) $saved->code;
        $this->done = true;
    }

    public function edit(): void
    {
        $this->done = false;
    }

    public function stop(StopPromotion $stop): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $promotion = $this->promotion();
        if ($promotion === null) {
            return;
        }
        try {
            $stop->handle($promotion, $this->actorId());
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();

            return;
        }
        session()->flash('catalog.notice', Translate::text('catalog::catalog.promotions.stopped', ['name' => $promotion->name->in()]));
        $this->redirect(route('catalog.offers'), navigate: true);
    }

    public function render(PromotionPreview $preview, PromotionBoard $board, BranchToday $today, RegistrationFees $fees): View
    {
        $locale = app()->getLocale();
        $promotion = $this->promotion();
        $day = $today->day();
        $state = $promotion?->loadCount('uses')->stateOn($day);
        $closed = $state === PromotionState::Finished || $state === PromotionState::Stopped;

        return view('catalog::livewire.promotion-editor', [
            ...$preview->handle([
                'name' => $this->name,
                'durations' => $this->durations,
                'discount' => $this->discount,
                'value' => $this->value,
                'from' => $this->from,
                'to' => $this->to,
                'who' => $this->who,
                'branches' => $this->branches,
                'atDesk' => $this->atDesk,
                'onSite' => $this->onSite,
                'codeOn' => $this->codeOn,
                'code' => $this->code,
                'limitOn' => $this->limitOn,
                'limit' => $this->limit,
                'existing' => $promotion !== null,
                'waivesFee' => $this->waivesFee,
            ], $locale),
            'row' => $promotion !== null ? $board->row($promotion->load('durations.offer'), $day, $locale) : null,
            'closed' => $closed,
            'canStop' => $promotion !== null && ! $closed,
            // Sans frais d'inscription nulle part, l'option ne se montre pas (sauf si elle est déjà cochée).
            'feeOption' => $this->waivesFee || $fees->anyOn(),
            'doneText' => $this->done && $promotion !== null ? $this->doneText($promotion, $day, $locale) : null,
        ])->title(Translate::text($promotion !== null ? 'catalog::catalog.promotions.edit_title' : 'catalog::catalog.promotions.new'));
    }

    /**
     * @return array{title: string, text: string}
     */
    private function doneText(OfferPromotion $promotion, string $today, string $locale): array
    {
        $later = $promotion->starts_on->toDateString() > $today;
        $name = $promotion->name->in($locale);
        $to = OfferTerms::day($promotion->ends_on->toDateString(), $locale);
        $t = fn (string $key, array $replace = []): string => Translate::text('catalog::catalog.promotions.'.$key, $replace, $locale);

        return [
            'title' => $t($later ? 'done_scheduled' : 'done_running', ['name' => $name]),
            'text' => ($later
                ? $t('done_later', ['from' => OfferTerms::day($promotion->starts_on->toDateString(), $locale), 'to' => $to])
                : $t('done_now', ['to' => $to]))
                .' '.$t($promotion->code !== null ? 'done_code' : 'done_auto', ['code' => (string) $promotion->code, 'label' => PromotionTerms::label($promotion, $locale)]),
        ];
    }

    private function promotion(): ?OfferPromotion
    {
        return $this->promotionId !== '' ? OfferPromotion::query()->where('public_id', $this->promotionId)->first() : null;
    }

    private function clearError(string $field): void
    {
        if ($this->errorField === $field) {
            $this->reset('error', 'errorField');
        }
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
