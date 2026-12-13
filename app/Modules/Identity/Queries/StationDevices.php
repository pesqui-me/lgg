<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Models\Station;

/**
 * Le poste d'accueil de cet appareil, d'après le jeton de son cookie.
 */
final readonly class StationDevices
{
    public const string COOKIE = 'ng_station';

    /** Durée de vie du cookie : le maximum accepté par les navigateurs (400 jours). */
    public const int COOKIE_DAYS = 400;

    public function find(mixed $token): ?Station
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        return Station::query()
            ->withoutGlobalScope('branch')
            ->where('token_hash', self::fingerprint($token))
            ->whereNull('revoked_at')
            ->first();
    }

    public static function fingerprint(string $token): string
    {
        return hash('sha256', $token);
    }
}
