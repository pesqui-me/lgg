<?php

declare(strict_types=1);

namespace App\Support\Home;

/**
 * Colonne d'un accueil : la large pour le travail du moment, l'étroite pour le contexte.
 */
enum HomeColumn: string
{
    case Main = 'main';
    case Side = 'side';
}
