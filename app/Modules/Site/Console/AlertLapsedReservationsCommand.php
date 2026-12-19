<?php

declare(strict_types=1);

namespace App\Modules\Site\Console;

use App\Modules\Site\Actions\AlertLapsedReservations;
use Illuminate\Console\Command;

final class AlertLapsedReservationsCommand extends Command
{
    protected $signature = 'site:alert-reservations';

    protected $description = 'Prévient le gérant des réservations du site dont le délai est passé sans paiement';

    public function handle(AlertLapsedReservations $alerts): int
    {
        $this->info((string) $alerts->handle());

        return self::SUCCESS;
    }
}
