<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/**
 * Les pièces qu'on garde sur un client. La carte étudiant ouvre les tarifs étudiants, la carte
 * professionnelle ceux d'une convention : leur date d'expiration compte.
 */
enum DocumentKind: string
{
    case StudentCard = 'student_card';
    case IdDocument = 'id_document';
    case WorkCard = 'work_card';
    case MedicalCertificate = 'medical_certificate';
    case Contract = 'contract';
    case Other = 'other';

    public function icon(): string
    {
        return match ($this) {
            self::StudentCard => 'graduation-cap',
            self::IdDocument, self::WorkCard => 'id-card',
            self::MedicalCertificate => 'heart-pulse',
            self::Contract => 'file-pen-line',
            self::Other => 'file',
        };
    }
}
