<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Models\Person;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sert la photo d'un client à l'équipe connectée qui peut voir les clients. Jamais en public.
 */
final class ClientPhotoController
{
    public function __invoke(string $client): Response
    {
        abort_unless(Gate::allows('clients.view'), 403);
        $path = Person::withTrashed()->where('public_id', $client)->value('photo_path');
        $disk = Storage::disk(ChangeClientPhoto::DISK);
        abort_if(! is_string($path) || ! $disk->exists($path), 404);

        return response((string) $disk->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
