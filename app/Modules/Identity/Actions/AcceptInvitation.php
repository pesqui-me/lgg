<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Models\Staff;
use Illuminate\Support\Facades\Password;

/**
 * Le membre du personnel choisit son mot de passe avec le lien d'invitation.
 */
final readonly class AcceptInvitation
{
    public function handle(string $email, string $token, string $password): Staff
    {
        $accepted = null;

        $status = Password::broker('invitations')->reset(
            ['email' => mb_strtolower(trim($email)), 'token' => $token, 'password' => $password],
            function (Staff $staff, string $password) use (&$accepted): void {
                $staff->password = $password;
                $staff->setRememberToken(null);
                $staff->save();
                $accepted = $staff;
            },
        );

        if ($status !== Password::PASSWORD_RESET || ! $accepted instanceof Staff || $accepted->isSuspended()) {
            throw LoginRefused::invalidInvitation();
        }

        return $accepted;
    }
}
