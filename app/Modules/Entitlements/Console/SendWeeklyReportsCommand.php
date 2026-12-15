<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Console;

use App\Modules\Entitlements\Actions\SendWeeklyReports;
use Illuminate\Console\Command;

final class SendWeeklyReportsCommand extends Command
{
    protected $signature = 'entitlements:weekly-report';

    protected $description = 'Envoie le point du lundi (renouvelés, pas renouvelés et pourquoi, pauses, gestes) au gérant et à la direction';

    public function handle(SendWeeklyReports $reports): int
    {
        $this->info((string) $reports->handle());

        return self::SUCCESS;
    }
}
