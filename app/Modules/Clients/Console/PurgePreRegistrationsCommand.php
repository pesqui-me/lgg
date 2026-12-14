<?php

declare(strict_types=1);

namespace App\Modules\Clients\Console;

use App\Modules\Clients\Actions\PurgePreRegistrations;
use Illuminate\Console\Command;

final class PurgePreRegistrationsCommand extends Command
{
    protected $signature = 'clients:purge-pre-registrations';

    protected $description = 'Efface les pré-inscriptions expirées et leurs selfies';

    public function handle(PurgePreRegistrations $purge): int
    {
        $this->info((string) $purge->handle());

        return self::SUCCESS;
    }
}
