<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => 'organisation',
        'branch' => 'succursale',
        'person' => 'personne',
    ],
    'settings' => [
        'inherited_from' => 'Hérité de : :scope',
        'default' => 'Valeur par défaut',
        'reset' => 'Revenir à la valeur héritée',
    ],
    'errors' => [
        'setting_unknown' => 'Le réglage « :key » n\'existe pas.',
        'setting_value' => 'La valeur saisie pour « :key » n\'est pas valide.',
        'setting_scope' => 'Le réglage « :key » ne peut pas être changé au niveau :scope.',
        'setting_scope_id' => 'Précisez la :scope concernée.',
        'branch_code_taken' => 'Le code « :code » est déjà utilisé par une autre succursale.',
        'branch_timezone' => 'Le fuseau horaire « :timezone » est inconnu.',
        'branch_licence_limit' => 'Votre licence permet :max succursale(s). Contactez l\'éditeur pour en ajouter.',
    ],
    'profile' => [
        'nav_description' => 'Nom, logo, couleur et coordonnées de l\'entreprise.',
        'title' => 'Organisation',
        'intro' => 'L\'identité de votre entreprise : elle apparaît dans l\'application, les e-mails et, plus tard, le site public.',
        'nav' => 'Organisation',
        'logo' => 'Logo',
        'logo_add' => 'Ajouter un logo',
        'logo_replace' => 'Remplacer le logo',
        'logo_remove' => 'Retirer le logo',
        'logo_hint' => 'PNG, JPG ou WebP, 1 Mo au plus. Fond transparent conseillé.',
        'logo_light' => 'Sur fond clair',
        'logo_dark' => 'Sur fond sombre',
        'logo_dark_hint' => 'Version claire du logo, pour le site public et la borne. Sans elle, le logo ci-contre est utilisé.',
        'uploading' => 'Envoi en cours…',
        'identity' => 'Identité et réglages',
        'name' => 'Nom de l\'entreprise',
        'color' => 'Couleur de la marque',
        'preview' => 'Aperçu',
        'contact_email' => 'E-mail de contact',
        'contact_phone' => 'Téléphone de contact',
        'currency' => 'Devise',
        'currency_hint' => 'Code à 3 lettres, ex. XOF, EUR.',
        'timezone' => 'Fuseau horaire',
        'locale' => 'Langue par défaut',
        'save' => 'Enregistrer',
        'saved' => 'Enregistré.',
    ],
    'locales' => [
        'fr' => 'Français',
        'en' => 'English',
        'zh' => '中文（简体）',
        'de' => 'Deutsch',
        'es' => 'Español',
    ],
];
