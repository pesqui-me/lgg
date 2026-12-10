<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Models\Staff;
use Illuminate\Support\Facades\RateLimiter;

/**
 * « Mot de passe oublié » : envoie un lien pour choisir un nouveau mot de passe. Ne dit jamais
 * si l'adresse existe ; 3 demandes par heure et par adresse/IP.
 */
final readonly class RequestPasswordReset
{
    public function __construct(private SendInvitation $send) {}

    public function handle(string $email, string $ip): void
    {
        $email = mb_strtolower(trim($email));
        $key = 'password-reset:'.$email.'|'.$ip;

        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw LoginRefused::throttled(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);

        $staff = Staff::query()->where('email', $email)->first();
        if ($staff !== null && ! $staff->isSuspended()) {
            $this->send->handle($staff, reset: true);
        }
    }
}
