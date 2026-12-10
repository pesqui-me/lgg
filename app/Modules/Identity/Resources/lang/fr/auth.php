<?php

declare(strict_types=1);

return [
    'login' => [
        'title' => 'Connexion',
        'email' => 'Adresse e-mail',
        'password' => 'Mot de passe',
        'remember' => 'Rester connecté',
        'submit' => 'Se connecter',
        'failed' => 'Adresse ou mot de passe incorrect.',
        'suspended' => 'Ce compte est suspendu. Contactez votre responsable.',
        'throttled' => 'Trop de tentatives. Réessayez dans :seconds secondes.',
    ],
    'invitation' => [
        'title' => 'Choisir votre mot de passe',
        'intro' => 'Bienvenue :name. Choisissez un mot de passe pour activer votre compte.',
        'password' => 'Nouveau mot de passe',
        'password_confirmation' => 'Confirmer le mot de passe',
        'submit' => 'Activer mon compte',
        'invalid' => 'Ce lien n\'est plus valide. Demandez une nouvelle invitation.',
        'mail_subject' => 'Votre accès à :app',
        'mail_body' => 'Bonjour :name, un compte a été créé pour vous sur :app. Choisissez votre mot de passe avec ce lien, valable 7 jours :',
        'mail_button' => 'Choisir mon mot de passe',
    ],
    'branch' => [
        'label' => 'Succursale',
        'all' => 'Toutes les succursales',
    ],
    'forgot' => [
        'link' => 'Mot de passe oublié ?',
        'title' => 'Mot de passe oublié',
        'intro' => 'Indiquez votre adresse e-mail : vous recevrez un lien pour choisir un nouveau mot de passe.',
        'submit' => 'Envoyer le lien',
        'sent' => 'Si un compte existe avec cette adresse, un lien vient de partir. Pensez à regarder dans les indésirables.',
        'back' => 'Retour à la connexion',
    ],
    'reset' => [
        'title' => 'Nouveau mot de passe',
        'intro' => 'Bonjour :name. Choisissez votre nouveau mot de passe.',
        'submit' => 'Enregistrer le mot de passe',
        'mail_subject' => 'Nouveau mot de passe pour :app',
        'mail_body' => 'Bonjour :name, vous avez demandé à changer votre mot de passe sur :app. Choisissez-le avec ce lien, valable 7 jours. Si vous n\'avez rien demandé, ignorez cet e-mail.',
        'mail_button' => 'Choisir un nouveau mot de passe',
    ],
];
