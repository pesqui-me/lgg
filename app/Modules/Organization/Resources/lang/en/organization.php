<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => 'organisation',
        'branch' => 'branch',
        'person' => 'person',
    ],
    'settings' => [
        'inherited_from' => 'Inherited from: :scope',
        'default' => 'Default value',
        'reset' => 'Reset to inherited value',
    ],
    'errors' => [
        'setting_unknown' => 'The setting ":key" does not exist.',
        'setting_value' => 'The value entered for ":key" is not valid.',
        'setting_scope' => 'The setting ":key" cannot be changed at :scope level.',
        'setting_scope_id' => 'Please specify the :scope.',
        'branch_code_taken' => 'The code ":code" is already used by another branch.',
        'branch_timezone' => 'The time zone ":timezone" is unknown.',
        'branch_licence_limit' => 'Your licence allows :max branch(es). Contact the publisher to add more.',
    ],
    'profile' => [
        'nav_description' => 'Company name, logo, colour and contact details.',
        'title' => 'Organisation',
        'intro' => 'Your company\'s identity: it appears in the app, in emails and, later, on the public website.',
        'nav' => 'Organisation',
        'logo' => 'Logo',
        'logo_add' => 'Add a logo',
        'logo_replace' => 'Replace the logo',
        'logo_remove' => 'Remove the logo',
        'logo_hint' => 'PNG, JPG or WebP, 1 MB max. Transparent background recommended.',
        'logo_light' => 'On a light background',
        'logo_dark' => 'On a dark background',
        'logo_dark_hint' => 'Light version of the logo, for the public website and the kiosk. Without it, the logo beside is used.',
        'uploading' => 'Uploading…',
        'identity' => 'Identity and settings',
        'name' => 'Company name',
        'color' => 'Brand colour',
        'preview' => 'Preview',
        'contact_email' => 'Contact email',
        'contact_phone' => 'Contact phone',
        'currency' => 'Currency',
        'currency_hint' => '3-letter code, e.g. XOF, EUR.',
        'timezone' => 'Time zone',
        'locale' => 'Default language',
        'save' => 'Save',
        'saved' => 'Saved.',
    ],
    'locales' => [
        'fr' => 'Français',
        'en' => 'English',
        'zh' => '中文（简体）',
        'de' => 'Deutsch',
        'es' => 'Español',
    ],
];
