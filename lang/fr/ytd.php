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
        'url_label' => 'Lien de la vidéo',
        'url_placeholder' => 'https://… ou identifiant YouTube',
        'analyze' => 'Analyser',
        'probing' => 'Analyse du lien…',
        'options_legend' => 'Options de téléchargement',
        'mode' => 'Type',
        'video' => 'Vidéo',
        'audio' => 'Audio',
        'height' => 'Qualité vidéo',
        'container' => 'Format vidéo',
        'audio_format' => 'Format audio',
        'audio_quality' => 'Qualité audio',
        'kbps' => ':value kb/s',
        'default_format' => 'Pas d\'options pour ce site : le format par défaut sera utilisé.',
        'start' => 'Télécharger',
        'progress_label' => 'Progression du téléchargement',
        'cancel' => 'Annuler',
        'done' => 'Téléchargement terminé',
        'download' => 'Télécharger le fichier',
        'new' => 'Nouveau téléchargement',
        'retry' => 'Réessayer',

        // Textes utilisés par le JavaScript (attribut data-labels).
        'js' => [
            'best' => 'Meilleure',
            'height' => ':heightp',
            'eta' => 'reste :eta',
            'network' => 'Impossible de contacter le serveur. Réessayez.',
            'server' => 'Erreur du serveur (code :status). Réessayez.',
            'cancelled' => 'Téléchargement annulé.',
            'failed' => 'Le téléchargement a échoué.',
            'status' => [
                'queued' => 'En attente…',
                'running' => 'Téléchargement…',
                'processing' => 'Finalisation…',
                'done' => 'Terminé',
                'failed' => 'Échec',
                'cancelled' => 'Annulé',
            ],
        ],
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
        'interrupted' => 'Le téléchargement a été interrompu. Relancez-le.',
    ],

    // Pages d'erreur HTTP (resources/views/errors/).
    'http_errors' => [
        'home' => 'Retour à l\'accueil',
        'gone' => 'Fichier expiré',
        '4xx' => 'La requête n\'a pas pu aboutir',
        '5xx' => 'Erreur du serveur',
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

    'update_command' => [
        'updated' => 'yt-dlp mis à jour : :before → :after.',
        'up_to_date' => 'yt-dlp est déjà à jour (:version).',
        'failed' => 'La mise à jour de yt-dlp a échoué (voir les logs).',
    ],

    'footer' => [
        'ytdlp_version' => 'yt-dlp :version',
    ],

    'cleanup_command' => [
        'summary' => 'Nettoyage : :ephemeral éphémère(s) expiré(s), :stale job(s) interrompu(s), :orphans fichier(s) orphelin(s), :rows ligne(s) supprimée(s).',
    ],
];
