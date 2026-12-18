<?php

declare(strict_types=1);

namespace App\Modules\Access\Enums;

/** Le sens d'un point d'accès : l'entrée, la sortie, ou les deux (2e passage = sortie). */
enum PointDirection: string
{
    case In = 'in';
    case Out = 'out';
    case Both = 'both';
}
