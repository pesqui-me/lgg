<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Enums\CardMethod;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\MemberCards;
use App\Modules\Clients\Support\CardSheet;
use App\Modules\Organization\Contracts\Branding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les cartes prêtes à imprimer, sans menu autour : une carte par page au format carte bancaire
 * (imprimante à cartes), ou des planches A4 de 10. Le verso suit chaque recto ; sur planche, il
 * est inversé de gauche à droite pour tomber au dos de la bonne carte en recto verso.
 */
final class MemberCardsPrintController
{
    public function __invoke(Request $request, MemberCards $cards, Branding $branding, IssueCardToken $tokens): Response
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $method = CardMethod::tryFrom((string) $request->query('format'));
        abort_unless($method !== null && $method->isPrint(), 404);

        $people = MemberCards::people(MemberCards::ids((string) $request->query('c', ''))[0]);
        abort_if($people === [], 404);
        foreach ($people as $person) {
            $tokens->handle($person);
        }

        $start = $method === CardMethod::Sheet ? max(1, min(CardSheet::PER_SHEET, (int) $request->query('start', '1'))) : 1;
        $views = $cards->for($people);
        $sheets = [];
        if ($method === CardMethod::Sheet) {
            foreach ($views as $j => $view) {
                $position = $start - 1 + $j;
                $sheets[intdiv($position, CardSheet::PER_SHEET)][$position % CardSheet::PER_SHEET] = $view;
            }
        }

        return response()->view('clients::cards.print', [
            'cards' => $views,
            'sheets' => $sheets,
            'method' => $method,
            'photo' => $request->boolean('photo'),
            'back' => $request->boolean('back'),
            'brand' => $branding->current(),
            'returnUrl' => route('clients.cards', ['c' => implode(',', array_map(fn (Person $p): string => $p->public_id, $people))]),
        ])->withHeaders(['Cache-Control' => 'private, no-store']);
    }
}
