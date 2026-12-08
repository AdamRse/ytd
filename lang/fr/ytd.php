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

    'probe' => [
        'url' => 'lien',
    ],

    // Erreurs yt-dlp (voir App\Services\YtDlp\ErrorMapper).
    'errors' => [
        'invalid_url' => 'Lien invalide : collez l\'adresse d\'une vidéo ou un identifiant YouTube.',
        'unsupported' => 'Ce lien n\'est pas pris en charge.',
        'private' => 'Cette vidéo est privée.',
        'unavailable' => 'Cette vidéo est indisponible ou a été supprimée.',
        'login_required' => 'Cette vidéo nécessite une connexion (restriction d\'âge ou contenu protégé).',
        'bot' => 'YouTube bloque temporairement les requêtes. Réessayez plus tard ou mettez à jour yt-dlp.',
        'geo' => 'Cette vidéo n\'est pas disponible dans ce pays.',
        'members_only' => 'Cette vidéo est réservée aux membres de la chaîne.',
        'paid' => 'Ce contenu est payant.',
        'premiere' => 'Cette première n\'a pas encore été diffusée.',
        'live_not_started' => 'Ce direct n\'a pas encore commencé.',
        'network' => 'Impossible de joindre le site. Vérifiez la connexion et réessayez.',
        'timeout' => 'L\'analyse a pris trop de temps. Réessayez plus tard.',
        'playlist' => 'Les playlists ne sont pas prises en charge.',
        'unknown' => 'Erreur inconnue lors de l\'analyse.',
        'probe_expired' => 'L\'analyse a expiré, veuillez relancer l\'analyse du lien.',
        'expired' => 'Le fichier a expiré, relancez le téléchargement.',
        'too_large' => 'Le fichier est trop volumineux (maximum : :max Mo).',
        'download_failed' => 'Le téléchargement a échoué.',
        'download_timeout' => 'Le téléchargement a pris trop de temps.',
    ],

    'options' => [
        'mode' => 'type',
        'height' => 'qualité vidéo',
        'container' => 'format vidéo',
        'audio_format' => 'format audio',
        'audio_quality' => 'qualité audio',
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
