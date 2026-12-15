<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferSummary;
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
 * Tunnel d'achat : l'offre choisie, l'identité du client, puis la page de paiement.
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

    public string $error = '';

    public function mount(string $club, string $offer): void
    {
        $this->club = $club;
        $this->offer = $offer;
        abort_if($this->summary() === null, 404);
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
            [, $url] = $place->handle(new OrderRequest($this->club, $this->offer, $this->name, $this->email, $this->phone, app()->getLocale()));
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
            'summary' => $offer,
            'locale' => app()->getLocale(),
        ])->title(Translate::text('site::site.purchase.title'));
    }

    private function card(): ?BranchCard
    {
        return app(Branches::class)->findByCode($this->club);
    }

    private function summary(): ?OfferSummary
    {
        $card = $this->card();

        return $card === null ? null : app(Offers::class)->findPublic($this->offer, $card->id, app()->getLocale());
    }
}
