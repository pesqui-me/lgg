<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Mail\InvitationMail;
use App\Modules\Identity\Models\Staff;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

/**
 * Envoie (ou renvoie) le lien qui permet de choisir son mot de passe et le retourne. Le jeton
 * n'est stocké que haché (table password_reset_tokens) ; il n'apparaît dans aucune notification.
 * Un nouveau lien remplace le précédent.
 */
final readonly class SendInvitation
{
    public function handle(Staff $staff, bool $sendMail = true, bool $reset = false): ?string
    {
        if ($staff->isSuspended()) {
            return null;
        }

        $broker = Password::broker('invitations');
        if (! $broker instanceof PasswordBroker) {
            return null;
        }

        $token = $broker->createToken($staff);
        $url = route('invitation.show', ['token' => $token, 'email' => $staff->email, ...($reset ? ['oubli' => 1] : [])]);

        if ($sendMail) {
            Mail::to($staff->email, $staff->name)
                ->locale($staff->locale ?? (string) config('app.locale'))
                ->send(new InvitationMail($staff->name, $url, $reset));
        }

        return $url;
    }
}
