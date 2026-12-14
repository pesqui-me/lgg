<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientNote;
use Carbon\CarbonImmutable;

/**
 * « Fait » sur un rappel : il quitte le bandeau « à savoir » et reste dans le journal, signé.
 */
final readonly class CompleteClientReminder
{
    public function handle(ClientNote $note, ?int $by = null): ClientNote
    {
        if (! $note->isReminder()) {
            throw ClientRefused::because('not_a_reminder');
        }
        if ($note->done_at === null) {
            $note->forceFill(['done_at' => CarbonImmutable::now(), 'done_by' => $by])->save();
        }

        return $note;
    }
}
