#!/bin/sh
# Point d'entrée commun aux services web, worker et scheduler (voir .docs/SPEC.md §Docker).
set -eu

cd /app

# Dossiers attendus dans le volume storage (absents si le volume date d'une ancienne image).
mkdir -p storage/app/downloads storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs

# yt-dlp : le volume partagé reçoit le binaire de l'image s'il est vide (copie atomique).
if [ ! -x /opt/ytdlp/yt-dlp ]; then
    cp /usr/local/share/ytdlp/yt-dlp "/opt/ytdlp/.yt-dlp.$$"
    mv -f "/opt/ytdlp/.yt-dlp.$$" /opt/ytdlp/yt-dlp
fi

# Caches Laravel (propres à chaque conteneur, l'environnement étant lu au démarrage).
php artisan optimize --no-interaction --quiet

# Seul le service web (FrankenPHP) applique les migrations.
if [ "${1:-}" = "frankenphp" ]; then
    db="${DB_DATABASE:-/app/database/sqlite/database.sqlite}"
    [ -f "$db" ] || touch "$db"
    php artisan migrate --force --no-interaction
fi

exec "$@"
