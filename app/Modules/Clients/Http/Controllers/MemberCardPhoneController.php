<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\LiveCardCodes;
use App\Modules\Clients\Queries\MemberCards;
use App\Modules\Clients\Support\MemberPagePanels;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use Symfony\Component\HttpFoundation\Response;

/**
 * La page du client sur son téléphone, ouverte par le lien envoyé sur WhatsApp ou par le QR code
 * du verso de sa carte. Sans compte : le jeton ne se devine pas, et l'accueil peut le remplacer.
 * En haut, ce que les modules y mettent (« Mon abonnement »…), puis la carte (sans la photo, qui
 * ne sort jamais de NOGYM sans connexion), puis le reste (« Mes venues »…). Le QR de la carte change
 * toutes les 30 secondes : la page reçoit les codes des prochaines heures (LiveCardCodes).
 */
final class MemberCardPhoneController
{
    public function __invoke(string $token, MemberCards $cards, Branding $branding, Branches $branches, MemberPagePanels $panels, LiveCardCodes $codes): Response
    {
        $person = Person::withTrashed()->with('convention')->where('card_token', strtolower($token))->first();
        // Une fiche fusionnée : la carte reste valable et montre la fiche gardée.
        for ($hops = 0; $person !== null && $person->merged_into_id !== null && $hops < 5; $hops++) {
            $person = Person::withTrashed()->with('convention')->find($person->merged_into_id);
        }
        $headers = ['Cache-Control' => 'private, no-cache, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];
        $brand = $branding->current();
        if ($person === null || $person->trashed()) {
            return response()->view('clients::cards.phone', ['card' => null, 'brand' => $brand, 'url' => null], 404)->withHeaders($headers);
        }

        $url = route('clients.card.phone', strtolower($token));

        return response()->view('clients::cards.phone', [
            'card' => $cards->one($person),
            'brand' => $brand,
            'url' => $url,
            'live' => ['url' => $url] + $codes->schedule(strtolower($token)),
            'token' => strtolower($token),
            'branch' => $person->home_branch_id === null ? null : ($branches->names([$person->home_branch_id])[$person->home_branch_id] ?? null),
            'top' => $panels->in(MemberPagePanels::TOP),
            'bottom' => $panels->in(MemberPagePanels::BOTTOM),
        ])->withHeaders($headers);
    }
}
