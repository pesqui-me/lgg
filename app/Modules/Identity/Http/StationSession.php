<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Illuminate\Support\Facades\Auth;

/**
 * Session ouverte sur un poste d'accueil partagé : quel poste, et l'heure de la dernière
 * activité de la personne (pour le verrouillage automatique).
 */
final class StationSession
{
    private const string KEY = 'identity.station';

    private const string SEEN = 'identity.station_seen';

    /** Heure du dernier verrouillage, affichée à l'écran verrouillé. */
    public const string LOCKED_AT = 'identity.station_locked_at';

    /** Le verrou vient de l'inactivité (sinon d'un geste). */
    public const string LOCKED_IDLE = 'identity.station_locked_idle';

    public static function start(int $stationId): void
    {
        session()->put(self::KEY, $stationId);
        session()->put(self::SEEN, now()->getTimestamp());
    }

    public static function id(): ?int
    {
        if (! app()->bound('session')) {
            return null;
        }
        $id = session()->get(self::KEY);

        return is_int($id) ? $id : null;
    }

    public static function active(): bool
    {
        return self::id() !== null;
    }

    public static function seen(): int
    {
        $seen = session()->get(self::SEEN);

        return is_int($seen) ? $seen : now()->getTimestamp();
    }

    public static function touch(int $timestamp): void
    {
        session()->put(self::SEEN, max(self::seen(), $timestamp));
    }

    /** Ferme la session de la personne et revient à l'écran verrouillé du poste. */
    public static function lock(bool $idle = false): void
    {
        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
        session()->flash(self::LOCKED_AT, now()->getTimestamp());
        session()->flash(self::LOCKED_IDLE, $idle);
    }
}
