<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Http\StationSession;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StationDevices;
use App\Modules\Identity\Queries\StationModeQuery;
use App\Support\Branches\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sur un poste d'accueil partagé : la session reste sur la succursale du poste et se verrouille
 * après quelques minutes sans activité (5 par défaut, réglable par succursale).
 *
 * L'inactivité vient du navigateur (en-tête X-Ng-Idle envoyé avec chaque requête Livewire) :
 * les rafraîchissements automatiques ne comptent donc pas comme de l'activité.
 */
final readonly class EnforceStation
{
    public const string IDLE_HEADER = 'X-Ng-Idle';

    public function __construct(
        private StationDevices $devices,
        private StationModeQuery $mode,
        private BranchContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user();
        if (! $staff instanceof Staff) {
            return $next($request);
        }

        $station = $this->devices->find($request->cookie(StationDevices::COOKIE));
        $sessionStation = StationSession::id();

        if ($sessionStation === null) {
            if ($station === null) {
                return $next($request);
            }
            // Connexion par e-mail sur un appareil déclaré comme poste : mêmes règles.
            StationSession::start($station->id);
            $sessionStation = $station->id;
        }

        if ($station === null || $station->id !== $sessionStation) {
            // Poste retiré (ou cookie effacé) : on ferme la session ouverte dessus.
            StationSession::lock();

            return redirect()->route('login');
        }

        $now = now()->getTimestamp();
        $limit = $this->mode->lockSeconds($station->branch_id);
        $idle = $request->header(self::IDLE_HEADER);
        $idleSeconds = is_string($idle) && ctype_digit($idle) ? (int) $idle : null;

        $expired = $idleSeconds !== null
            ? $idleSeconds >= $limit
            : $now - StationSession::seen() >= $limit;

        if ($expired) {
            StationSession::lock(idle: true);

            return redirect()->route('station.lock');
        }

        StationSession::touch($idleSeconds === null ? $now : $now - $idleSeconds);
        $this->context->set($station->branch_id);

        return $next($request);
    }
}
