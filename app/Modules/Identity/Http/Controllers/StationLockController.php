<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\StationSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * « Verrouiller » sur le poste partagé (bouton ou minuterie d'inactivité).
 */
final class StationLockController
{
    public function __invoke(Request $request): RedirectResponse
    {
        // « idle » vient de la minuterie du navigateur : il ne change que la phrase affichée.
        StationSession::lock(idle: $request->boolean('idle'));

        return redirect()->route('station.lock');
    }
}
