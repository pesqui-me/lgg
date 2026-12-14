<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Actions\AddClientDocument;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientDocuments;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sert une pièce jointe à l'équipe connectée qui gère les clients. Jamais en public, jamais en
 * cache partagé ; un PDF s'ouvre dans un bac à sable (aucun script).
 */
final class ClientDocumentController
{
    public function __invoke(string $client, string $document): Response
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $person = Person::withTrashed()->where('public_id', $client)->firstOrFail();
        $doc = ClientDocument::query()->where('person_id', $person->id)->where('public_id', $document)->firstOrFail();
        $disk = Storage::disk(AddClientDocument::DISK);
        abort_if($doc->path === null || ! $disk->exists($doc->path), 404);

        $filename = Str::slug(ClientDocuments::name($doc)).'-'.$person->code.($doc->isPdf() ? '.pdf' : '.jpg');

        return response((string) $disk->get($doc->path), 200, [
            'Content-Type' => $doc->mime,
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; object-src 'self'",
        ]);
    }
}
