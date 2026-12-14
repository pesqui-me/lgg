<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\MemberCards;
use App\Modules\Organization\Contracts\Branding;
use Symfony\Component\HttpFoundation\Response;

/**
 * La carte de membre sur le téléphone du client, ouverte par le lien envoyé sur WhatsApp ou par
 * le QR code du verso. Sans compte : le jeton ne se devine pas. La page montre ce que montre la
 * carte imprimée, sans la photo, qui ne sort jamais de NOGYM sans connexion.
 */
final class MemberCardPhoneController
{
    public function __invoke(string $token, MemberCards $cards, Branding $branding): Response
    {
        $person = Person::withTrashed()->with('convention')->where('card_token', strtolower($token))->first();
        // Une fiche fusionnée : la carte reste valable et montre la fiche gardée.
        for ($hops = 0; $person !== null && $person->merged_into_id !== null && $hops < 5; $hops++) {
            $person = Person::withTrashed()->with('convention')->find($person->merged_into_id);
        }
        $headers = ['Cache-Control' => 'private, no-cache', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];
        $brand = $branding->current();
        if ($person === null || $person->trashed()) {
            return response()->view('clients::cards.phone', ['card' => null, 'brand' => $brand, 'url' => null], 404)->withHeaders($headers);
        }

        return response()->view('clients::cards.phone', [
            'card' => $cards->one($person),
            'brand' => $brand,
            'url' => route('clients.card.phone', strtolower($token)),
        ])->withHeaders($headers);
    }
}
