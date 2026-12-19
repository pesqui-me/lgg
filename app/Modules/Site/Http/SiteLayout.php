<?php

declare(strict_types=1);

namespace App\Modules\Site\Http;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Data\BranchCard;
use App\Modules\Site\Queries\SiteButtons;
use Illuminate\View\View;

/**
 * Ce que la mise en page du site montre sur chaque page : le WhatsApp des clubs (celui du club
 * seul sur sa page et ses offres).
 */
final readonly class SiteLayout
{
    public function __construct(private SiteButtons $buttons, private Branches $branches) {}

    public function compose(View $view): void
    {
        // « siteClub » et non « club » : une boucle sur les clubs laisse une variable $club derrière elle.
        $club = $view->getData()['siteClub'] ?? null;
        // La page d'une offre (Livewire) ne passe pas le club à la mise en page : on le lit dans l'adresse.
        $code = request()->route('club');
        if (! $club instanceof BranchCard && is_string($code)) {
            $club = $this->branches->findByCode($code);
        }
        $clubs = $club instanceof BranchCard ? [$club] : $this->branches->directory();
        $contacts = $this->buttons->whatsapp($clubs);
        // Un club sans WhatsApp sur sa page : on propose ceux des autres clubs plutôt que rien.
        if ($contacts === [] && $club instanceof BranchCard) {
            $contacts = $this->buttons->whatsapp($this->branches->directory());
        }

        $view->with('siteWhatsapp', $contacts);
        // Sur la page d'une offre, une barre d'achat occupe le bas de l'écran du téléphone.
        $view->with('siteWhatsappLift', request()->routeIs('site.purchase'));
        // La page d'un club a déjà WhatsApp dans sa barre du bas et ses boutons.
        $view->with('siteWhatsappFloat', ! request()->routeIs('site.club'));
    }
}
