<?php

declare(strict_types=1);

return [
    'nav' => [
        'label' => 'Navigation principale',
        'clubs' => 'Nos clubs',
        'offers' => 'Offres',
        'contact' => 'Contact',
        'language' => 'Langue',
    ],
    'defaults' => [
        'hero_title' => 'Entraînez-vous. Bougez. Vivez.',
        'hero_subtitle' => 'Des clubs équipés, des coachs présents et des abonnements simples. Choisissez votre club et commencez dès aujourd\'hui.',
        'about' => 'Nous accueillons tous les niveaux, du premier entraînement à la préparation de compétition. Nos équipes vous accompagnent à chaque séance.',
    ],
    'home' => [
        'cta_offers' => 'Voir les offres',
        'cta_clubs' => 'Trouver un club',
        'clubs_title' => 'Nos clubs',
        'no_club' => 'Nos clubs arrivent bientôt.',
        'see_club' => 'Offres et infos',
        'offers_title' => 'Nos offres',
        'offers_from' => 'Tarifs à :club. Chaque club a ses propres prix.',
        'no_offer' => 'Les offres seront bientôt en ligne.',
        'all_offers' => 'Toutes les offres',
        'about_title' => ':brand, c\'est quoi ?',
    ],
    'offer' => [
        'buy' => 'Acheter',
        'all_clubs' => 'Accès à tous nos clubs',
        'one_club' => 'Accès au club :club',
    ],
    'club' => [
        'offers_title' => 'Offres de ce club',
        'buy_at_desk' => 'Le paiement en ligne arrive bientôt : abonnez-vous à l\'accueil du club.',
    ],
    'purchase' => [
        'title' => 'Acheter',
        'your_details' => 'Vos coordonnées',
        'details_hint' => 'Elles servent à vous envoyer votre reçu et à vous accueillir au club.',
        'name' => 'Nom et prénom',
        'email' => 'E-mail',
        'phone' => 'Téléphone',
        'phone_hint' => 'Le numéro Mobile Money si vous payez par Mobile Money.',
        'continue' => 'Payer :amount',
        'wait' => 'Un instant…',
    ],
    'order' => [
        'title' => 'Votre commande',
        'paid' => 'Paiement confirmé',
        'thanks' => 'Merci :name !',
        'code_label' => 'Votre code de commande',
        'next' => 'Présentez ce code à l\'accueil de :club pour activer votre accès.',
        'email_sent' => 'Un reçu a été envoyé à :email.',
        'pending' => 'Paiement en attente',
        'pending_title' => 'Nous attendons la confirmation',
        'pending_hint' => 'Si vous venez de payer, la confirmation arrive dans quelques instants : actualisez la page. Sinon, vous pouvez reprendre le paiement.',
        'pay' => 'Reprendre le paiement',
        'offer' => 'Offre',
        'club' => 'Club',
        'amount' => 'Montant',
    ],
    'receipt' => [
        'subject' => ':brand — votre reçu :code',
        'title' => 'Merci :name !',
        'intro' => 'Votre paiement à :brand est confirmé.',
        'button' => 'Voir ma commande',
    ],
    'footer' => [
        'tagline' => 'Le sport, ensemble.',
        'powered' => 'Propulsé par NOGYM',
    ],
    'studio' => [
        'nav' => 'Studio du site',
        'title' => 'Studio du site',
        'intro' => 'Les textes de la page d\'accueil, dans chaque langue. Un champ vide reprend le texte par défaut.',
        'view' => 'Voir le site',
        'saved' => 'Textes enregistrés.',
        'save' => 'Enregistrer',
        'default_hint' => 'Par défaut : « :text »',
        'fields' => [
            'hero_title' => 'Grand titre',
            'hero_subtitle' => 'Sous-titre',
            'about' => 'À propos',
        ],
    ],
    'errors' => [
        'offer_unavailable' => 'Cette offre n\'est plus en vente dans ce club.',
        'payment_unavailable' => 'Le paiement en ligne n\'est pas disponible pour le moment. Vous pouvez vous abonner à l\'accueil du club.',
        'too_many' => 'Trop de tentatives. Réessayez dans une heure ou contactez le club.',
    ],
];
