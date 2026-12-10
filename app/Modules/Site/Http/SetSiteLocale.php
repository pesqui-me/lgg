<?php

declare(strict_types=1);

namespace App\Modules\Site\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Langue du site public : ?lang=xx (retenue pour la visite), sinon celle du navigateur,
 * sinon la langue principale de l'installation.
 */
final class SetSiteLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = (array) config('app.supported_locales', ['fr']);
        $asked = $request->query('lang');

        if (is_string($asked) && in_array($asked, $supported, true)) {
            $request->session()->put('site_locale', $asked);
        }

        $locale = $request->session()->get('site_locale');
        if (! is_string($locale) || ! in_array($locale, $supported, true)) {
            $locale = $request->getPreferredLanguage($supported) ?? (string) config('app.locale', 'fr');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
