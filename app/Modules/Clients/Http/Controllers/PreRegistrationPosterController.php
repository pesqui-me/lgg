<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Affiche A4 de pré-inscription d'une succursale, prête à imprimer : le QR code mène à la page
 * publique du club. Réservée à la direction.
 */
final class PreRegistrationPosterController
{
    public function __invoke(string $club, Branches $branches, BranchContext $context): View
    {
        abort_unless(Gate::allows('organization.manage_branch_settings'), 403);
        $branch = $branches->findByCode(mb_strtoupper($club));
        abort_if($branch === null || ($context->isSet() && $context->id() !== $branch->id), 404);
        $url = route('clients.pre.form', ['club' => mb_strtolower($branch->code)]);

        return view('clients::pre.poster', [
            'branch' => $branch,
            'url' => $url,
            'shortUrl' => preg_replace('#^https?://#', '', $url),
        ]);
    }
}
