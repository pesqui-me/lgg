<?php

declare(strict_types=1);

namespace App\Modules\Shell\Http\Controllers;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Shell\Queries\AppIcons;
use App\Support\I18n\Translate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * L'application installable (écran d'accueil du téléphone, de la tablette ou de l'ordinateur) :
 * son manifeste et ses icônes tirés de l'identité de l'entreprise, le service worker et la page
 * hors connexion.
 */
final class AppController
{
    /** Fond de l'écran de lancement : la couleur de fond de la gestion. */
    private const string BACKGROUND = '#f6f5f2';

    public function manifest(Branding $branding, AppIcons $icons): JsonResponse
    {
        $name = self::name($branding);
        $version = $icons->version();
        $icon = fn (int $size, string $purpose): array => [
            'src' => route('app.icon', ['variant' => ($purpose === 'maskable' ? 'maskable-' : '').$size]).'?v='.$version,
            'sizes' => $size.'x'.$size,
            'type' => 'image/png',
            'purpose' => $purpose,
        ];

        return response()->json([
            'id' => '/admin',
            'name' => $name,
            'short_name' => $name,
            'description' => Translate::text('shell::shell.app.description'),
            'lang' => app()->getLocale(),
            'dir' => 'ltr',
            'start_url' => '/admin',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => self::BACKGROUND,
            'theme_color' => '#ffffff',
            'icons' => [$icon(192, 'any'), $icon(512, 'any'), $icon(512, 'maskable')],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function icon(string $variant, AppIcons $icons): Response
    {
        $maskable = str_starts_with($variant, 'maskable-');
        $size = (int) ($maskable ? substr($variant, 9) : $variant);
        abort_unless(in_array($size, AppIcons::SIZES, true) && $variant === ($maskable ? 'maskable-' : '').$size, 404);

        return response($icons->png($size, $maskable), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function serviceWorker(): Response
    {
        $manifest = public_path('build/manifest.json');
        $version = is_file($manifest) ? substr((string) md5_file($manifest), 0, 12) : 'dev';

        return response()->view('shell::app.service-worker', ['version' => $version, 'offline' => route('app.offline', [], false)], 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache',
        ]);
    }

    public function offline(Branding $branding): Response
    {
        return response()->view('shell::app.offline', ['name' => self::name($branding), 'color' => $branding->current()->color]);
    }

    private static function name(Branding $branding): string
    {
        $name = trim($branding->current()->name);

        return $name === '' ? (string) config('app.name') : $name;
    }
}
