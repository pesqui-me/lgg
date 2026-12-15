<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Console;

use App\Modules\Entitlements\Actions\SendDueReminders;
use Illuminate\Console\Command;

final class SendRemindersCommand extends Command
{
    protected $signature = 'entitlements:send-reminders';

    protected $description = 'Envoie les rappels automatiques aux clients (fins d\'abonnement, de pause, carnets) et prévient l\'équipe';

    public function handle(SendDueReminders $reminders): int
    {
        $this->info((string) $reminders->handle());

        return self::SUCCESS;
    }
}
