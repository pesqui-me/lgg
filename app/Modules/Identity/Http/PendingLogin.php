<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Actions\SendLoginCode;
use App\Modules\Identity\Models\Staff;

/**
 * Connexion en attente du code e-mail, gardée dans la session (10 minutes au plus).
 */
final class PendingLogin
{
    private const string KEY = 'identity.pending_login';

    public static function start(Staff $staff, bool $remember): void
    {
        session()->put(self::KEY, ['staff' => $staff->id, 'remember' => $remember, 'at' => now()->getTimestamp()]);
    }

    public static function staff(): ?Staff
    {
        $pending = session()->get(self::KEY);
        if (! is_array($pending) || ! is_int($pending['staff'] ?? null) || ! is_int($pending['at'] ?? null)) {
            return null;
        }

        if (now()->getTimestamp() > $pending['at'] + SendLoginCode::VALID_MINUTES * 60) {
            self::forget();

            return null;
        }

        $staff = Staff::query()->find($pending['staff']);

        return $staff === null || $staff->isSuspended() ? null : $staff;
    }

    public static function remember(): bool
    {
        $pending = session()->get(self::KEY);

        return is_array($pending) && ($pending['remember'] ?? false) === true;
    }

    public static function forget(): void
    {
        session()->forget(self::KEY);
    }
}
