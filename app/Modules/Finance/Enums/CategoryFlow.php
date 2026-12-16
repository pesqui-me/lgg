<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/** Une catégorie de dépense (l'argent sort) ou d'entrée (l'argent entre, hors vente). */
enum CategoryFlow: string
{
    case Out = 'out';
    case In = 'in';
}
