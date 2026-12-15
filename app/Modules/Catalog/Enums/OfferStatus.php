<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

/**
 * Une offre en brouillon n'est vendue nulle part, ni au comptoir ni sur le site.
 * L'archivage (suppression douce) la retire de la vente sans rien effacer.
 */
enum OfferStatus: string
{
    case Draft = 'draft';
    case OnSale = 'on_sale';
}
