<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Console;

use App\Modules\Notifications\Actions\SendDueDigests;
use Illuminate\Console\Command;

final class SendDigestsCommand extends Command
{
    protected $signature = 'notifications:send-digests';

    protected $description = 'Envoie les résumés dont l\'heure est passée';

    public function handle(SendDueDigests $digests): int
    {
        $this->info((string) $digests->handle());

        return self::SUCCESS;
    }
}
