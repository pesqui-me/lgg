<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Models\PreRegistration;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sert le selfie d'une pré-inscription de la succursale courante à l'équipe qui voit les clients.
 */
final class PreRegistrationPhotoController
{
    public function __invoke(string $pre): Response
    {
        abort_unless(Gate::allows('clients.view'), 403);
        $path = PreRegistration::query()->valid()->where('public_id', $pre)->value('photo_path');
        $disk = Storage::disk(ChangeClientPhoto::DISK);
        abort_if(! is_string($path) || ! $disk->exists($path), 404);

        return response((string) $disk->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
