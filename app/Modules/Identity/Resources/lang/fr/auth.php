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
];
