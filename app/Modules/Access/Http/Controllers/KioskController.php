<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Modules\Access\Actions\PairKiosk;
use App\Modules\Access\Actions\PassAtKiosk;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Queries\AccessPoints;
use App\Modules\Access\Queries\Room;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * La borne libre-service : une tablette fixée à l'entrée, sans compte. Elle s'appaire une fois
 * avec le code de Réglages › Accès et garde un jeton (cookie) ; chaque carte présentée devant sa
 * caméra passe par PassAtKiosk. Mince : lire, appeler l'action, répondre.
 */
final class KioskController
{
    public const string COOKIE = 'ng_kiosk';

    /** Cinq ans : la tablette reste appairée tant qu'on ne change pas son code. */
    private const int COOKIE_MINUTES = 60 * 24 * 365 * 5;

    private const array HEADERS = ['Cache-Control' => 'private, no-cache, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'];

    public function show(Request $request, AccessPoints $points, Branding $branding, Branches $branches, Room $room): Response
    {
        $point = $points->byToken(self::token($request));
        if ($point === null) {
            return redirect()->route('access.kiosk.pair');
        }
        $point->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();

        return response()->view('access::kiosk.show', [
            'point' => $point,
            'brand' => $branding->current(),
            'branch' => $branches->names([$point->branch_id])[$point->branch_id] ?? '',
            'timezone' => $room->timezone($point->branch_id),
        ])->withHeaders(self::HEADERS);
    }

    public function pairForm(Branding $branding): Response
    {
        return response()->view('access::kiosk.pair', ['brand' => $branding->current()])->withHeaders(self::HEADERS);
    }

    public function pair(Request $request, PairKiosk $pair): RedirectResponse
    {
        $code = $request->input('code');
        try {
            [, $token] = $pair->handle(is_string($code) ? $code : '');
        } catch (AccessRefused $e) {
            return redirect()->route('access.kiosk.pair')->withErrors(['code' => $e->getMessage()])->withInput();
        }

        return redirect()->route('access.kiosk')->withCookie(Cookie::make(self::COOKIE, $token, self::COOKIE_MINUTES, '/borne', null, $request->isSecure(), true, false, 'lax'));
    }

    public function pass(Request $request, AccessPoints $points, PassAtKiosk $pass, BranchContext $context): JsonResponse
    {
        $point = $points->byToken(self::token($request));
        if ($point === null) {
            return response()->json(['paired' => false], 401);
        }
        if (! $point->isActive()) {
            return response()->json(self::off($point));
        }
        $code = $request->input('code');
        $context->set($point->branch_id);

        return response()->json($pass->handle($point, is_string($code) ? $code : '')->toArray(), 200, self::HEADERS);
    }

    private static function token(Request $request): ?string
    {
        $token = $request->cookie(self::COOKIE);

        return is_string($token) ? $token : null;
    }

    /**
     * @return array<string, string|null>
     */
    private static function off(AccessPoint $point): array
    {
        return ['tone' => 'no', 'kicker' => Translate::text('access::access.kiosk.off.kicker'), 'title' => $point->name, 'line' => Translate::text('access::access.kiosk.off.line'), 'extra' => null, 'photo' => null];
    }
}
