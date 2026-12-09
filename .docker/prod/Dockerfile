# Image de production YTD (voir .docs/SPEC.md §Docker).
# Une seule image pour les services web (FrankenPHP), worker et scheduler.
# Build depuis la racine du dépôt : docker compose -f compose.prod.yaml build

ARG PHP_IMAGE=dunglas/frankenphp:1-php8.6-trixie

# --- Assets front (Vite) ---
FROM node:24-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# --- Base PHP commune (extensions) ---
FROM ${PHP_IMAGE} AS base
RUN install-php-extensions pcntl intl zip opcache pdo_sqlite mbstring

# --- Dépendances PHP (composer, sans dev) ---
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi

# --- Image finale ---
FROM base

ARG UID=1000
ARG GID=1000

# ffmpeg + python3 (yt-dlp est un zipapp python), deno (runtime JS requis par yt-dlp pour YouTube).
RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg python3 ca-certificates curl \
    && rm -rf /var/lib/apt/lists/*
COPY --from=denoland/deno:bin /deno /usr/local/bin/deno

# Binaire yt-dlp embarqué : copié dans le volume partagé /opt/ytdlp au démarrage s'il manque.
RUN mkdir -p /usr/local/share/ytdlp \
    && curl -fsSL https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp -o /usr/local/share/ytdlp/yt-dlp \
    && chmod a+rx /usr/local/share/ytdlp/yt-dlp

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY .docker/prod/php.ini $PHP_INI_DIR/conf.d/99-ytd.ini
COPY .docker/prod/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 .docker/prod/entrypoint.sh /usr/local/bin/ytd-entrypoint

WORKDIR /app
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build

# Utilisateur non-root ; les dossiers des volumes lui appartiennent (copiés à la création du volume).
RUN groupadd -g ${GID} ytd \
    && useradd -m -u ${UID} -g ytd -s /usr/sbin/nologin ytd \
    && setcap -r /usr/local/bin/frankenphp \
    && mkdir -p /opt/ytdlp /app/database/sqlite /app/storage/app/downloads \
    && chown -R ytd:ytd /app/storage /app/bootstrap/cache /app/database/sqlite /opt/ytdlp /data/caddy /config/caddy

USER ytd

ENV YTD_YTDLP_BIN=/opt/ytdlp/yt-dlp \
    DB_DATABASE=/app/database/sqlite/database.sqlite

EXPOSE 8080

# Le healthcheck de l'image de base vise l'API admin de Caddy (désactivée) : celui du service web est dans compose.prod.yaml.
HEALTHCHECK NONE

ENTRYPOINT ["ytd-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
