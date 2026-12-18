<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

/**
 * Ce qui arrive à une offre, pour son historique.
 */
enum OfferEventKind: string
{
    case Created = 'created';
    case Published = 'published';
    case Updated = 'updated';
    case PriceChanged = 'price_changed';
    case PriceScheduled = 'price_scheduled';
    case ScheduleCancelled = 'schedule_cancelled';
    case Archived = 'archived';
    case Restored = 'restored';
    case CodeLocked = 'code_locked';
    case RateAdded = 'rate_added';
    case RateChanged = 'rate_changed';
    case RateRemoved = 'rate_removed';
    case PromotionAdded = 'promotion_added';
    case PromotionChanged = 'promotion_changed';
    case PromotionStopped = 'promotion_stopped';
    case ShowcaseChanged = 'showcase_changed';
    /** Heures d'accès ou visites dans une autre salle (module Accès). */
    case AccessChanged = 'access_changed';
}
