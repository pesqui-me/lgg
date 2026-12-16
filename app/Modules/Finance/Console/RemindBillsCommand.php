<?php

declare(strict_types=1);

namespace App\Modules\Finance\Console;

use App\Modules\Finance\Actions\RemindBills;
use Illuminate\Console\Command;

final class RemindBillsCommand extends Command
{
    protected $signature = 'finance:remind-bills';

    protected $description = 'Prévient des échéances des dépenses qui reviennent (loyer, électricité…) qui approchent ou sont passées';

    public function handle(RemindBills $reminders): int
    {
        $this->info((string) $reminders->handle());

        return self::SUCCESS;
    }
}
