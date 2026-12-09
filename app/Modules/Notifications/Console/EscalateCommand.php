<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Console;

use App\Modules\Notifications\Actions\EscalateOverdueItems;
use Illuminate\Console\Command;

final class EscalateCommand extends Command
{
    protected $signature = 'notifications:escalate';

    protected $description = 'Transmet au niveau au-dessus les éléments à traiter restés sans suite';

    public function handle(EscalateOverdueItems $escalate): int
    {
        $this->info((string) $escalate->handle());

        return self::SUCCESS;
    }
}
