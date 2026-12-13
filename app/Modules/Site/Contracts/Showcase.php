<?php

declare(strict_types=1);

namespace App\Modules\Site\Contracts;

use App\Modules\Site\Data\SiteImageView;

/**
 * La vitrine de l'entreprise vue hors du site public : image et citation de la page de
 * connexion, réglées dans le Studio.
 */
interface Showcase
{
    /** Image de la page de connexion (null : pas d'image, la page reste sobre). */
    public function loginImage(): ?SiteImageView;

    /** Citation de la page de connexion, dans la langue demandée (texte par défaut sinon). */
    public function loginQuote(?string $locale = null): string;
}
