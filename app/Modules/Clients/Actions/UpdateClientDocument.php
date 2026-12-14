<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientDocument;
use Carbon\CarbonImmutable;

/**
 * Corrige ce qu'on a dit d'une pièce (son type, sa précision, sa date d'expiration) sans la
 * reprendre en photo.
 */
final readonly class UpdateClientDocument
{
    public function handle(ClientDocument $document, DocumentKind $kind, ?string $label, ?CarbonImmutable $expiresOn): ClientDocument
    {
        if ($document->trashed()) {
            throw ClientRefused::because('document_gone');
        }
        $label = AddClientDocument::label($kind, $label, $expiresOn);
        $document->forceFill([
            'kind' => $kind,
            'label' => $label,
            'expires_on' => $expiresOn?->toDateString(),
        ])->save();

        return $document;
    }
}
