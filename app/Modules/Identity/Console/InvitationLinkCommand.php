<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Actions\SendInvitation;
use App\Modules\Identity\Models\Staff;
use Illuminate\Console\Command;

/**
 * Secours : affiche un nouveau lien pour (re)choisir son mot de passe, si l'e-mail ne part pas
 * ou si le lien est perdu. Le lien précédent ne marche plus.
 */
final class InvitationLinkCommand extends Command
{
    protected $signature = 'identity:password-link {email : Adresse e-mail du compte}';

    protected $description = 'Affiche un nouveau lien (7 jours) pour choisir son mot de passe';

    public function handle(SendInvitation $send): int
    {
        $staff = Staff::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        $url = $staff === null ? null : $send->handle($staff, sendMail: false);

        if ($url === null) {
            $this->error('Aucun compte actif avec cette adresse.');

            return self::FAILURE;
        }

        $this->info('Lien pour choisir le mot de passe (valable 7 jours) :');
        $this->line($url);

        return self::SUCCESS;
    }
}
