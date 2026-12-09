<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Models\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Connexion du personnel : 5 essais par minute et par adresse/IP, compte suspendu refusé.
 */
final readonly class AttemptLogin
{
    public function handle(string $email, string $password, bool $remember, string $ip): Staff
    {
        $email = mb_strtolower(trim($email));
        $key = 'login:'.$email.'|'.$ip;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw LoginRefused::throttled(RateLimiter::availableIn($key));
        }

        if (! Auth::attempt(['email' => $email, 'password' => $password], $remember)) {
            RateLimiter::hit($key, 60);

            throw LoginRefused::failed();
        }

        $staff = Auth::user();
        if (! $staff instanceof Staff || $staff->isSuspended()) {
            Auth::logout();

            throw LoginRefused::suspended();
        }

        RateLimiter::clear($key);

        return $staff;
    }
}
