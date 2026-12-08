<?php

declare(strict_types=1);

// Configuration propre à YTD (voir .docs/SPEC.md §Config).
return [
    // Hash bcrypt du mot de passe partagé ; vide → connexion toujours refusée.
    'password_hash' => (string) env('YTD_PASSWORD_HASH', ''),

    // Taille totale maximale des fichiers conservés (Mo).
    'storage_max_mb' => (int) env('YTD_STORAGE_MAX_MB', 5120),

    // Taille maximale d'un fichier (Mo), indépendante de storage_max_mb.
    'file_max_mb' => (int) env('YTD_FILE_MAX_MB', 2048),

    // Durée de vie des fichiers non conservés (minutes).
    'ephemeral_ttl' => (int) env('YTD_EPHEMERAL_TTL_MINUTES', 60),

    // Nombre de processus worker (supervisor en dev, réplicas en prod).
    'workers' => (int) env('YTD_WORKERS', 1),

    // Timeout d'un job (secondes) ; DB_QUEUE_RETRY_AFTER doit être supérieur.
    'job_timeout' => (int) env('YTD_JOB_TIMEOUT', 3600),

    // Binaire yt-dlp (prod : /opt/ytdlp/yt-dlp, volume partagé).
    'ytdlp_bin' => (string) env('YTD_YTDLP_BIN', '/usr/local/bin/yt-dlp'),

    // Mise à jour quotidienne automatique de yt-dlp.
    'ytdlp_auto_update' => (bool) env('YTD_YTDLP_AUTO_UPDATE', true),

    // Dossier des fichiers téléchargés (non configurable par env).
    'downloads_path' => storage_path('app/downloads'),

    // Flux SSE de progression (non configurable par env ; réduit dans les tests).
    'sse' => [
        // Durée maximale d'une connexion (secondes) ; le navigateur se reconnecte ensuite.
        'max_seconds' => 120,
        // Intervalle entre deux lectures de la ligne (secondes).
        'interval' => 1,
        // Commentaire « ping » envoyé après ce délai sans message (secondes).
        'ping_seconds' => 15,
    ],
];
