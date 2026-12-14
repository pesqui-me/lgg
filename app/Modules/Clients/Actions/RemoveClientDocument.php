<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\ClientDocument;
use Illuminate\Support\Facades\Storage;

/**
 * Retire une pièce jointe : le fichier est effacé tout de suite (une pièce d'identité ne traîne
 * pas sur le disque), la ligne reste pour le journal (« Carte étudiant retirée par … »).
 */
final readonly class RemoveClientDocument
{
    public function handle(ClientDocument $document, ?int $by = null): void
    {
        if ($document->trashed()) {
            return;
        }
        $path = $document->path;
        $document->forceFill(['path' => null, 'deleted_by' => $by])->save();
        $document->delete();
        if ($path !== null) {
            Storage::disk(AddClientDocument::DISK)->delete($path);
        }
    }
}
