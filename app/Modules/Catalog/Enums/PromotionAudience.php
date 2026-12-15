<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

/**
 * Qui profite d'une promotion.
 */
enum PromotionAudience: string
{
    /** Clients actuels et nouveaux. */
    case All = 'all';

    /** Une personne qui n'a jamais eu d'abonnement ni de carnet (une découverte ne compte pas). */
    case NewClients = 'new';
}
