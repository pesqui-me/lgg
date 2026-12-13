<?php

declare(strict_types=1);

namespace App\Support\Navigation;

/**
 * Où une entrée apparaît : le menu principal (au plus 7 par rôle) ou la page des réglages.
 */
enum NavSection: string
{
    case Main = 'main';
    case Settings = 'settings';
}
