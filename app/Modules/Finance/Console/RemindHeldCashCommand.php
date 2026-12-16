<?php

declare(strict_types=1);

namespace App\Modules\Finance\Console;

use App\Modules\Finance\Actions\RemindHeldCash;
use Illuminate\Console\Command;

final class RemindHeldCashCommand extends Command
{
    protected $signature = 'finance:remind-held';

    protected $description = 'Prévient la direction de l\'argent gardé « en main » au-delà du délai de sa salle';

    public function handle(RemindHeldCash $reminders): int
    {
        $this->info((string) $reminders->handle());

        return self::SUCCESS;
    }
}
