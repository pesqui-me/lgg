<?php

declare(strict_types=1);

namespace App\Support\Clients;

/** Comment le client est entré : carte passée au scan, « Entrée » sur sa fiche, ou borne libre-service. */
enum EntrySource: string
{
    case Scan = 'scan';
    case Desk = 'desk';
    case Kiosk = 'kiosk';
}
