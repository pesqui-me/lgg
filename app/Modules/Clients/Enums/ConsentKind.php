<?php

declare(strict_types=1);

namespace App\Modules\Clients\Enums;

/**
 * Ce que le client accepte, canal par canal : recevoir les offres du club, et sa photo sur la
 * carte de membre. Chaque accord est daté (table client_consents, ajout seul).
 */
enum ConsentKind: string
{
    case OffersWhatsApp = 'offers_whatsapp';
    case OffersSms = 'offers_sms';
    case OffersEmail = 'offers_email';
    case CardPhoto = 'card_photo';

    /**
     * Sans réponse du client : les offres ne s'envoient qu'avec son accord ; la photo, utile pour
     * le reconnaître, figure sur la carte tant qu'il ne l'a pas refusée.
     */
    public function byDefault(): bool
    {
        return $this === self::CardPhoto;
    }

    public function icon(): string
    {
        return match ($this) {
            self::OffersWhatsApp => 'message-circle',
            self::OffersSms => 'message-square',
            self::OffersEmail => 'mail',
            self::CardPhoto => 'id-card',
        };
    }
}
