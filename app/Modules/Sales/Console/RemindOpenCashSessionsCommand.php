<?php

declare(strict_types=1);

namespace App\Modules\Sales\Console;

use App\Modules\Sales\Actions\RemindOpenCashSessions;
use Illuminate\Console\Command;

final class RemindOpenCashSessionsCommand extends Command
{
    protected $signature = 'sales:remind-cash';

    protected $description = 'Prévient le gérant des caisses encore ouvertes à l\'heure du rappel de leur salle';

    public function handle(RemindOpenCashSessions $reminders): int
    {
        $this->info((string) $reminders->handle());

        return self::SUCCESS;
    }
}
