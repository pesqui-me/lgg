<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\DocumentKind;
use App\Support\Clients\AlertSource;
use App\Support\Clients\ClientAlert;
use App\Support\I18n\Translate;

/**
 * En tête de fiche : une pièce expirée ou qui expire dans la semaine. Pour une carte étudiant,
 * on rappelle pourquoi elle compte (les tarifs étudiants). « Remplacer » mène au bloc Documents.
 */
final readonly class DocumentAlerts implements AlertSource
{
    public function __construct(
        private ClientDocuments $documents,
    ) {}

    public function alerts(int $personId): array
    {
        return array_map(fn (array $w): ClientAlert => new ClientAlert(
            $w['expired'] ? 'danger' : 'warning',
            'file-warning',
            $w['text'],
            Translate::text($w['document']->kind === DocumentKind::StudentCard ? 'clients::clients.documents.why_student' : 'clients::clients.documents.why_other'),
            Translate::text('clients::clients.documents.replace'),
            '#doc-'.$w['document']->public_id,
        ), $this->documents->warnings($personId));
    }
}
