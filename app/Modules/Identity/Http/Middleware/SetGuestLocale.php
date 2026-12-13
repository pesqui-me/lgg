<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Langue des pages de connexion : ?lang=xx (retenue pour la visite), sinon celle du
 * navigateur, sinon la langue principale de l'installation.
 */
final class SetGuestLocale
{
    public const string SESSION_KEY = 'guest_locale';

    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = (array) config('app.supported_locales', ['fr']);
        $asked = $request->query('lang');

        if (is_string($asked) && in_array($asked, $supported, true)) {
            $request->session()->put(self::SESSION_KEY, $asked);
        }

        $locale = $request->session()->get(self::SESSION_KEY);
        if (! is_string($locale) || ! in_array($locale, $supported, true)) {
            $locale = $request->getPreferredLanguage($supported) ?? (string) config('app.locale', 'fr');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
