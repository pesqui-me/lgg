<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientNote;

/**
 * Retire une note. Son auteur peut le faire le jour même (une faute de frappe, la mauvaise
 * fiche) ; ensuite, seul un responsable le peut. La note reste en base, effacée en douceur.
 */
final readonly class DeleteClientNote
{
    public function handle(ClientNote $note, ?int $by, bool $canManageAll = false): void
    {
        $own = $by !== null && $note->created_by === $by && $note->created_at->isToday();
        if (! $own && ! $canManageAll) {
            throw ClientRefused::because('note_not_yours');
        }
        $note->delete();
    }
}
