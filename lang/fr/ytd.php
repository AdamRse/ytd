<?php

declare(strict_types=1);

// Textes de l'interface YTD.
return [
    'app_name' => 'YTD',
    'tagline' => 'Téléchargeur de vidéos',

    'auth' => [
        'title' => 'Connexion',
        'password' => 'Mot de passe',
        'submit' => 'Se connecter',
        'logout' => 'Déconnexion',
        'unauthenticated' => 'Session expirée, veuillez vous reconnecter.',
    ],

    'home' => [
        'title' => 'Accueil',
        'placeholder' => 'Vous êtes connecté.',
    ],

    'password_command' => [
        'ask' => 'Nouveau mot de passe',
        'confirm' => 'Confirmez le mot de passe',
        'too_short' => 'Le mot de passe doit contenir au moins :min caractères.',
        'mismatch' => 'Les mots de passe ne correspondent pas.',
        'no_env' => 'Fichier .env introuvable : :path',
        'written' => 'YTD_PASSWORD_HASH mis à jour dans :path.',
    ],
];
