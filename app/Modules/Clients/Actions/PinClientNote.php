<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientNote;
use Carbon\CarbonImmutable;

/**
 * Met une note « à savoir » (en tête de fiche) ou la renvoie dans le journal.
 */
final readonly class PinClientNote
{
    public function handle(ClientNote $note, bool $pinned = true): ClientNote
    {
        if ($pinned === $note->isPinned()) {
            return $note;
        }
        if ($pinned && ClientNote::query()->where('person_id', $note->person_id)->pinned()->count() >= AddClientNote::MAX_PINNED) {
            throw ClientRefused::because('too_many_pinned');
        }
        $note->forceFill(['pinned_at' => $pinned ? CarbonImmutable::now() : null])->save();

        return $note;
    }
}
