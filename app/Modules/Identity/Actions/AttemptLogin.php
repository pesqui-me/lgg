<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Models\Staff;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Vérifie l'adresse et le mot de passe du personnel, sans ouvrir de session : la connexion
 * s'achève ensuite directement ou après le code reçu par e-mail.
 * 5 essais par minute et par adresse/IP ; compte suspendu refusé.
 */
final readonly class AttemptLogin
{
    public function handle(string $email, string $password, string $ip): Staff
    {
        $email = mb_strtolower(trim($email));
        $key = 'login:'.$email.'|'.$ip;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw LoginRefused::throttled(RateLimiter::availableIn($key));
        }

        $staff = Staff::query()->where('email', $email)->first();
        // Même temps de réponse qu'une adresse existe ou non : on vérifie toujours une empreinte
        // (une empreinte factice, calculée une fois puis gardée, pour une adresse inconnue).
        $valid = Hash::check($password, $staff->password ?? Cache::rememberForever(
            'identity:login-dummy-hash',
            static fn (): string => Hash::make(Str::random(32)),
        ));

        if ($staff === null || $staff->password === null || ! $valid) {
            RateLimiter::hit($key, 60);

            throw LoginRefused::failed();
        }

        if ($staff->isSuspended()) {
            throw LoginRefused::suspended();
        }

        RateLimiter::clear($key);

        return $staff;
    }
}
