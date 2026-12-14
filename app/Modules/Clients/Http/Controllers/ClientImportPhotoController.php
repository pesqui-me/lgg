<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Actions\ImportClientPhoto;
use App\Modules\Clients\Exceptions\ClientRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Une photo d'un lot, envoyée par le navigateur (déjà réduite). Répond toujours en JSON :
 * la fiche trouvée, ou pourquoi la photo n'a pas été posée (pas de fiche, photo déjà là).
 */
final class ClientImportPhotoController
{
    public function __invoke(Request $request, ImportClientPhoto $import): JsonResponse
    {
        abort_unless(Gate::allows('clients.import'), 403);

        $request->validate([
            'photo' => ['required', 'file', 'max:5120'],
            'name' => ['required', 'string', 'max:190'],
        ]);
        $file = $request->file('photo');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $person = $import->handle((string) $request->input('name'), (string) $file->get(), $request->boolean('replace'));
        } catch (ClientRefused $e) {
            return response()->json(['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'code' => $person->code, 'name' => $person->fullName()]);
    }
}
