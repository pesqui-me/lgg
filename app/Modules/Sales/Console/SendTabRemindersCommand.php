<?php

declare(strict_types=1);

namespace App\Modules\Sales\Console;

use App\Modules\Sales\Actions\SendTabReminders;
use Illuminate\Console\Command;

final class SendTabRemindersCommand extends Command
{
    protected $signature = 'sales:remind-tabs';

    protected $description = 'Rappelle par e-mail aux clients les ardoises ouvertes depuis le délai de leur salle';

    public function handle(SendTabReminders $reminders): int
    {
        $this->info((string) $reminders->handle());

        return self::SUCCESS;
    }
}
