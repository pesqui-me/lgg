<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Queries\MemberVisitDays;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * « Mes venues », sur le téléphone du client : un carré par jour sur les 30 derniers jours,
 * plein les jours où il est venu.
 */
final class MemberVisits extends Component
{
    #[Locked]
    public string $token;

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function render(Clients $clients, MemberVisitDays $visits): View
    {
        $client = $clients->byCardToken($this->token);

        return view('entitlements::livewire.member-visits', [
            'days' => $client === null ? null : $visits->for($client->id),
            'locale' => app()->getLocale(),
        ]);
    }
}
