<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SendInvitation;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Queries\StaffAccess;
use Illuminate\Console\Command;

/**
 * Crée le premier propriétaire d'une installation et affiche son lien d'invitation.
 * Aucun mot de passe ne passe par la console : la personne le choisit avec le lien.
 */
final class CreateOwnerCommand extends Command
{
    protected $signature = 'identity:create-owner {email : Adresse e-mail du propriétaire} {name : Nom affiché}';

    protected $description = 'Crée le premier propriétaire et affiche le lien pour choisir son mot de passe';

    public function handle(StaffAccess $access, InviteStaff $invite, SendInvitation $send): int
    {
        if ($access->activeOwnersCount() > 0) {
            $this->error('Un propriétaire existe déjà : il invite les suivants depuis l\'application.');

            return self::FAILURE;
        }

        $staff = $invite->handle(new NewStaff((string) $this->argument('name'), (string) $this->argument('email'), Role::Owner));

        // Lien affiché ici (valable 7 jours) : il remplace celui de l'e-mail d'invitation.
        $url = $send->handle($staff, sendMail: false);
        if ($url === null) {
            return self::FAILURE;
        }

        $this->info('Propriétaire créé. Lien pour choisir le mot de passe (valable 7 jours) :');
        $this->line($url);

        return self::SUCCESS;
    }
}
