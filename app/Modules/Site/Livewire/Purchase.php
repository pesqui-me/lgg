<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Data\BranchCard;
use App\Modules\Site\Actions\PlaceOrder;
use App\Modules\Site\Data\OrderRequest;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tunnel d'achat : l'offre choisie à son prix en ligne (promotion comprise, code promo possible),
 * l'identité du client, puis la page de paiement.
 */
#[Layout('site::layout')]
final class Purchase extends Component
{
    #[Locked]
    public string $club = '';

    #[Locked]
    public string $offer = '';

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    /** Code promo appliqué (vide = aucun). */
    #[Locked]
    public string $code = '';

    public string $codeInput = '';

    public string $codeMessage = '';

    public bool $codeOk = false;

    public string $error = '';

    public function mount(string $club, string $offer): void
    {
        $this->club = $club;
        $this->offer = $offer;
        abort_if($this->summary() === null, 404);
    }

    /** Un code promo : il vaut s'il est en cours dans ce club et baisse le prix de cette offre. */
    public function applyCode(Offers $offers): void
    {
        $code = mb_strtoupper(trim($this->codeInput));
        $card = $this->card();
        if ($code === '' || $card === null) {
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

        $label = $offers->promoCode($code, $card->id, true, app()->getLocale());
        $this->codeInput = $code;
        if ($label === null) {
            $this->reset('code', 'codeOk');
            $this->codeMessage = Translate::text('site::site.purchase.code_unknown');

            return;
        }
        $this->code = $code;
        $quote = $this->summary();
        $this->codeOk = $quote !== null && $quote->isPromotion() && $quote->label === $label;
        $this->codeMessage = Translate::text($this->codeOk ? 'site::site.purchase.code_ok' : 'site::site.purchase.code_not_here', ['label' => $label]);
    }

    public function submit(PlaceOrder $place): void
    {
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
            [, $url] = $place->handle(new OrderRequest($this->club, $this->offer, $this->name, $this->email, $this->phone, app()->getLocale(), $this->code !== '' ? $this->code : null));
        } catch (OrderRefused $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->redirect($url);
    }

    public function render(): View
    {
        $card = $this->card();
        $offer = $this->summary();

        return view('site::livewire.purchase', [
            'card' => $card,
            'quote' => $offer,
            'summary' => $offer?->offer,
            'locale' => app()->getLocale(),
        ])->title(Translate::text('site::site.purchase.title'));
    }

    private function card(): ?BranchCard
    {
        return app(Branches::class)->findByCode($this->club);
    }

    /** L'offre à son prix en ligne du jour, avec le code promo donné. */
    private function summary(): ?PriceQuote
    {
        $card = $this->card();

        return $card === null ? null : app(Offers::class)->publicQuote($this->offer, $card->id, app()->getLocale(), $this->code !== '' ? $this->code : null);
    }
}
