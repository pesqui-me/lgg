<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\BranchCard;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Site\Actions\PlaceOrder;
use App\Modules\Site\Data\OrderRequest;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Queries\OfferCards;
use App\Modules\Site\Queries\Reservations;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * La page d'une offre sur le site : on choisit la durée (chacune à son prix en ligne, ce qu'elle
 * fait gagner), on voit le prix final et pourquoi, puis « Acheter » ouvre la feuille de paiement
 * (coordonnées, puis la page du fournisseur). L'adresse accepte l'offre ou l'une de ses durées.
 *
 * @phpstan-import-type OfferCard from OfferCards
 */
#[Layout('site::layout')]
final class Purchase extends Component
{
    #[Locked]
    public string $club = '';

    /** L'offre (ou l'une de ses durées, d'un ancien lien). */
    #[Locked]
    public string $offer = '';

    /** La durée choisie. */
    #[Url(as: 'duree')]
    public string $duration = '';

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    /** Code promo appliqué (vide = aucun). */
    #[Locked]
    public string $code = '';

    public string $codeInput = '';

    public string $codeMessage = '';

    public bool $codeOk = false;

    /** Ce contact est déjà client : les promotions « nouveaux clients » ne lui sont plus proposées. */
    #[Locked]
    public bool $returning = false;

    /** La feuille de paiement est ouverte. */
    public bool $sheet = false;

    /** Réserver et payer à l'accueil plutôt que payer en ligne. */
    public bool $reserve = false;

    public string $error = '';

    /** @var array<string, list<PriceQuote>> les prix du jour, lus une fois par requête */
    private array $quotes = [];

    public function mount(string $club, string $offer): void
    {
        $this->club = $club;
        $card = $this->card($offer);
        abort_if($card === null, 404);
        $this->offer = $card['offer'];
        $ids = array_map(fn (PriceQuote $q): string => $q->offer->publicId, $card['quotes']);
        if (in_array($offer, $ids, true)) {
            $this->duration = $offer;
        } elseif (! in_array($this->duration, $ids, true)) {
            $this->duration = $ids[0];
        }
    }

    public function pick(string $publicId): void
    {
        $card = $this->card($this->offer);
        if ($card !== null && in_array($publicId, array_map(fn (PriceQuote $q): string => $q->offer->publicId, $card['quotes']), true)) {
            $this->duration = $publicId;
            $this->error = '';
        }
    }

    public function openSheet(bool $reserve = false): void
    {
        $this->error = '';
        $this->reserve = $reserve;
        $this->sheet = true;
    }

    public function closeSheet(): void
    {
        $this->sheet = false;
    }

    /** Un code promo : il vaut s'il est en cours dans ce club ; le prix le plus bas reste. */
    public function applyCode(Offers $offers): void
    {
        $code = mb_strtoupper(trim($this->codeInput));
        $branch = $this->branch();
        if ($code === '' || $branch === null) {
            $this->reset('code', 'codeInput', 'codeMessage', 'codeOk');

            return;
        }
        $key = 'site-code:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            $this->codeOk = false;
            $this->codeMessage = Translate::text('site::site.errors.too_many');

            return;
        }
        RateLimiter::hit($key, 600);

        $label = $offers->promoCode($code, $branch->id, true, app()->getLocale());
        $this->codeInput = $code;
        if ($label === null) {
            $this->reset('code', 'codeOk');
            $this->codeMessage = Translate::text('site::site.purchase.code_unknown');

            return;
        }
        $this->code = $code;
        $quote = $this->selected();
        $this->codeOk = $quote !== null && $quote->isPromotion() && $quote->label === $label;
        $this->codeMessage = Translate::text($this->codeOk ? 'site::site.purchase.code_ok' : 'site::site.purchase.code_not_here', ['label' => $label]);
    }

    public function submit(PlaceOrder $place): void
    {
        $this->sheet = true;
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ().-]{6,30}$/'],
        ]);

        $key = 'site-order:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->error = Translate::text('site::site.errors.too_many');

            return;
        }
        RateLimiter::hit($key, 3600);

        try {
            // Paiement en ligne coupé : on réserve toujours, le client paie à l'accueil.
            $reserve = $this->reserve || ! $this->canPay();
            [, $url] = $place->handle(new OrderRequest($this->club, $this->duration, $this->name, $this->email, $this->phone, app()->getLocale(), $this->code !== '' ? $this->code : null, $this->returning), $reserve);
        } catch (OrderRefused $e) {
            $this->error = $e->getMessage();
            // La promotion « nouveaux clients » ne vaut pas pour ce contact : le prix sans elle s'affiche.
            if ($e->reason === 'promo_not_new') {
                $this->returning = true;
                $this->reset('codeMessage', 'codeOk');
            }

            return;
        }

        $this->redirect($url);
    }

    public function render(OfferCards $cards, Offers $offers): View
    {
        $branch = $this->branch();
        $card = $this->card($this->offer);
        $quote = $this->selected();
        $locale = app()->getLocale();

        $durations = [];
        foreach ($card['quotes'] ?? [] as $q) {
            $months = $cards->months($q);
            $durations[] = [
                'publicId' => $q->offer->publicId,
                'label' => $q->offer->durationLabel !== '' ? $q->offer->durationLabel : $q->offer->name,
                'price' => $q->price,
                'perMonth' => $months > 1 ? $cards->monthly($q) : null,
                'discount' => $cards->discount($card['quotes'], $q),
                'promo' => $q->isPromotion(),
            ];
        }

        return view('site::livewire.purchase', [
            'card' => $card,
            'branch' => $branch,
            'quote' => $quote,
            'summary' => $quote?->offer,
            'durations' => $durations,
            'months' => $quote !== null ? $cards->months($quote) : 0,
            'monthly' => $quote !== null ? $cards->monthly($quote) : null,
            'saving' => $quote !== null && $card !== null ? $cards->saving($card['quotes'], $quote) : null,
            'rates' => $offers->reservedRates($this->offer, $locale),
            // Frais d'inscription d'un nouveau client : annoncés ici, comptés à la commande (téléphone, e-mail).
            'fee' => $quote !== null && $branch !== null && ! $this->returning ? $offers->registrationFee($branch->id, [$quote], $locale) : null,
            'highlights' => $quote !== null && $card !== null ? $this->highlights($quote, $card['allBranches'], $branch) : [],
            // Paiement en ligne ouvert (ou rien à payer) ; sinon on réserve et on paie à l'accueil.
            'canPay' => $this->canPay(),
            'reserving' => $this->reserve || ! $this->canPay(),
            'hours' => $branch !== null ? app(Reservations::class)->hours($branch->id) : 0,
            'locale' => $locale,
        ])->title($card !== null ? $card['name'].' · '.($branch->name ?? '') : Translate::text('site::site.purchase.title'));
    }

    /**
     * Ce que l'offre donne, en phrases courtes : la durée, les clubs, la pause, la découverte.
     *
     * @return list<string>
     */
    private function highlights(PriceQuote $quote, bool $allBranches, ?BranchCard $branch): array
    {
        $offer = $quote->offer;
        // Les points forts choisis par le club d'abord, puis ce que l'offre donne.
        $lines = [...$offer->highlights, OfferTerms::describe($offer->kind, $offer->durationValue, $offer->durationUnit, $offer->sessions)];
        $lines[] = $allBranches
            ? Translate::text('site::site.offer.all_clubs')
            : Translate::text('site::site.offer.one_club', ['club' => $branch->name ?? '']);
        if ($offer->kind === OfferKind::Membership && $offer->allowPause) {
            $lines[] = Translate::text('site::site.offer.pause');
        }
        if ($offer->kind === OfferKind::Trial) {
            $lines[] = Translate::text('site::site.offer.trial_once');
        }

        return $lines;
    }

    /** Le paiement en ligne est ouvert pour ce club, ou il n'y a rien à payer. */
    private function canPay(): bool
    {
        $branch = $this->branch();
        $quote = $this->selected();
        if ($branch === null || $quote === null) {
            return false;
        }

        return $quote->price->isZero() || app(Payments::class)->isAvailable((string) app(Settings::class)->get('organization.currency', $branch->id));
    }

    private function branch(): ?BranchCard
    {
        return app(Branches::class)->findByCode($this->club);
    }

    /**
     * L'offre et ses durées en vente sur le site ici, au prix en ligne du jour (code promo compris).
     *
     * @return OfferCard|null
     */
    private function card(string $offerOrDuration): ?array
    {
        $branch = $this->branch();
        if ($branch === null) {
            return null;
        }
        $key = $this->code.'|'.($this->returning ? '1' : '0');
        $this->quotes[$key] ??= app(Offers::class)->publicQuotes($branch->id, app()->getLocale(), $this->code !== '' ? $this->code : null, $this->returning);

        return app(OfferCards::class)->card($this->quotes[$key], $offerOrDuration);
    }

    private function selected(): ?PriceQuote
    {
        foreach ($this->card($this->offer)['quotes'] ?? [] as $quote) {
            if ($quote->offer->publicId === $this->duration) {
                return $quote;
            }
        }

        return null;
    }
}
