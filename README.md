# YTD

Interface web pour télécharger des vidéos (YouTube et autres sites supportés par [yt-dlp](https://github.com/yt-dlp/yt-dlp)).
Laravel 13 · Blade · Tailwind · SQLite · conteneurisé avec Docker. Aucune dépendance à installer sur la machine hôte hormis Docker.

## Développement (Laravel Sail)

Prérequis : Docker + Docker Compose.

```bash
git clone <repo> ytd && cd ytd

# Dépendances PHP sans PHP sur l'hôte
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd)":/var/www/html -w /var/www/html \
    laravelsail/php84-composer:latest composer install --ignore-platform-reqs

cp .env.example .env
alias sail='./vendor/bin/sail'      # à mettre dans ~/.bashrc

sail build                          # image de dev (PHP, ffmpeg, yt-dlp, deno)
sail up -d
sail artisan key:generate
touch database/database.sqlite && sail artisan migrate
sail artisan ytd:password           # définit le mot de passe d'accès
sail npm install
sail npm run dev                    # Vite (HMR), laisser tourner
```

Application : http://localhost (port modifiable via `APP_PORT` dans `.env`).
Le worker de file d'attente et le scheduler tournent automatiquement dans le conteneur (supervisord).

Tests : `sail artisan test` (Pest), `sail npm run test:js` (Vitest).
Commandes utiles : `sail bin pint`, `sail shell`, `sail logs -f`, `sail down`.
Changer `YTD_WORKERS` : modifier `.env` puis `sail up -d --force-recreate`.

## Commandes artisan

En dev, préfixer par `sail` (`sail artisan …`).

| Commande | Rôle |
|---|---|
| `artisan ytd:password` | demande le mot de passe d'accès (masqué, 8 caractères min., confirmation) et écrit `YTD_PASSWORD_HASH` dans `.env` |
| `artisan ytd:password --show` | affiche seulement le hash, sans toucher `.env` (pour un fichier d'env de prod) |
| `artisan ytd:cleanup` | nettoyage (planifié toutes les 15 min) : éphémères expirés/servis, jobs bloqués → échec, fichiers orphelins, lignes terminées sans fichier de plus de 30 jours |
| `artisan ytd:update-ytdlp` | met à jour yt-dlp (`yt-dlp -U`) ; planifié chaque jour à 04:00 (heure de Paris) si `YTD_YTDLP_AUTO_UPDATE=true` |
| `artisan migrate` | crée / met à jour les tables SQLite |
| `artisan test [--filter=X]` | lance les tests Pest |
| `artisan queue:failed` | liste les jobs de téléchargement en échec |
| `artisan queue:retry all` / `queue:flush` | relance / supprime les jobs en échec |
| `artisan schedule:list` | liste les tâches planifiées |
| `artisan optimize:clear` | vide les caches (config, routes, vues) après un changement de `.env` en prod |
| `artisan pail` | suit les logs de l'application en direct |
| `artisan tinker` | console PHP dans le contexte de l'application |

## Configuration

Variables `YTD_*` dans `.env` (détail : `.docs/SPEC.md` §Config) :

| Variable | Défaut | Rôle |
|---|---|---|
| `YTD_PASSWORD_HASH` | — | hash du mot de passe (`sail artisan ytd:password`) |
| `YTD_STORAGE_MAX_MB` | 5120 | taille totale des fichiers conservés en cache |
| `YTD_FILE_MAX_MB` | 2048 | taille max d'un fichier |
| `YTD_EPHEMERAL_TTL_MINUTES` | 60 | durée de vie d'un fichier trop gros pour le cache |
| `YTD_WORKERS` | 1 | téléchargements simultanés |
| `YTD_JOB_TIMEOUT` | 3600 | durée max d'un téléchargement (s) — `DB_QUEUE_RETRY_AFTER` doit être supérieur |
| `YTD_YTDLP_AUTO_UPDATE` | true | mise à jour quotidienne de yt-dlp |

Couleurs de l'interface : variables `--color-*` dans `resources/css/app.css` (`@theme`).

## Production

Image Docker unique (FrankenPHP + PHP 8.6, ffmpeg, yt-dlp, deno), trois services : `web` (HTTP sur `127.0.0.1:8080`), `worker` (téléchargements), `scheduler` (nettoyage, mise à jour de yt-dlp). Le TLS et l'exposition publique sont assurés par le nginx de l'hôte. Détails techniques : `.docs/SPEC.md` §Docker.

Prérequis : Docker + Docker Compose ≥ 2.24, un nginx sur l'hôte avec un certificat (ex. certbot).

### Installation

```bash
git clone <repo> ytd && cd ytd
alias ytd='docker compose -f compose.prod.yaml'   # à mettre dans ~/.bashrc

cp .env.production.example .env
ytd build

# Clé de l'application → coller la valeur dans APP_KEY= du .env
ytd run --rm --no-deps web php artisan key:generate --show

# Mot de passe d'accès → coller le hash dans YTD_PASSWORD_HASH='…' (garder les guillemets simples)
ytd run --rm --no-deps web php artisan ytd:password --show

nano .env          # APP_URL=https://ytd.mondomaine.fr, YTD_* (tailles, workers…)
ytd up -d          # migrations appliquées au démarrage du service web
ytd ps             # web doit être « healthy »
```

Vérification de l'image (facultatif, projet isolé sur le port 18080, tout est supprimé à la fin) : `.docker/prod/smoke-test.sh`.

Variables propres à la prod dans `.env` : `YTD_PORT` (port local, défaut 8080), `SESSION_SECURE_COOKIE=true` (HTTPS obligatoire), `LOG_CHANNEL=stderr`. Ne pas modifier `DB_DATABASE` ni `YTD_YTDLP_BIN` (chemins des volumes).
Après toute modification du `.env` : `ytd up -d` (les conteneurs concernés sont recréés, caches Laravel régénérés au démarrage). Changer `YTD_WORKERS` fonctionne de la même façon.

### nginx de l'hôte

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name ytd.mondomaine.fr;
    # ssl_certificate / ssl_certificate_key : gérés par certbot

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    # Progression en direct (SSE) : pas de tampon, connexion longue.
    location ~ ^/downloads/.+/events$ {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_http_version 1.1;
        proxy_set_header Connection "";
        proxy_buffering off;
        proxy_cache off;
        proxy_read_timeout 300s;
    }

    # Fichiers téléchargés : envoi direct au navigateur, sans fichier temporaire nginx.
    location ~ ^/downloads/.+/file$ {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_max_temp_file_size 0;
        proxy_read_timeout 3600s;
    }
}

server {
    listen 80;
    server_name ytd.mondomaine.fr;
    return 301 https://$host$request_uri;
}
```

Adapter le port si `YTD_PORT` a été changé, puis `sudo nginx -t && sudo systemctl reload nginx`.

### Mise à jour

```bash
cd ytd
git pull
ytd up -d --build    # reconstruit l'image et recrée les conteneurs (migrations automatiques)
docker image prune -f
```

Les données (base, fichiers en cache, sessions, binaire yt-dlp) sont dans des volumes et survivent à la reconstruction. Un téléchargement en cours pendant la mise à jour est interrompu (marqué en échec par le nettoyage).

### Sauvegardes

Volumes (préfixés par le nom du projet `ytd`) :

| Volume | Contenu | À sauvegarder |
|---|---|---|
| `ytd_ytd-db` | base SQLite (historique, file d'attente) | oui |
| `ytd_ytd-storage` | fichiers téléchargés, sessions, cache | facultatif (le cache se reconstitue) |
| `ytd_ytd-ytdlp` | binaire yt-dlp mis à jour | non (recréé depuis l'image si vide) |

Plus le fichier `.env` (clé, hash du mot de passe).

```bash
# Sauvegarde (arrêt bref pour une copie cohérente de SQLite)
ytd stop
docker run --rm -v ytd_ytd-db:/data:ro -v "$PWD":/backup debian:trixie-slim \
    tar czf /backup/ytd-db-$(date +%F).tar.gz -C /data .
ytd start

# Restauration
ytd down
docker volume rm ytd_ytd-db
docker run --rm -v ytd_ytd-db:/data -v "$PWD":/backup debian:trixie-slim \
    tar xzpf /backup/ytd-db-AAAA-MM-JJ.tar.gz -C /data
ytd up -d
```

### Dépannage

- **YouTube refuse les téléchargements** (« Sign in to confirm », formats manquants, erreurs 403) : yt-dlp est souvent simplement trop ancien. Mise à jour immédiate : `ytd exec scheduler php artisan ytd:update-ytdlp` (le binaire est partagé par tous les services). La version courante s'affiche en pied de page.
- **Logs** : `ytd logs -f` (ou `ytd logs -f worker`). Jobs en échec : `ytd exec web php artisan queue:failed`.
- **Progression figée puis affichée d'un coup** : le tampon nginx est actif sur le flux SSE ; vérifier le bloc `location ~ ^/downloads/.+/events$`.
- **Déconnexion immédiate / erreur 419 après connexion** : site servi en HTTP alors que `SESSION_SECURE_COOKIE=true`, ou `X-Forwarded-Proto` non transmis par nginx. Vérifier aussi `APP_URL`.
- **Connexion toujours refusée** : `YTD_PASSWORD_HASH` vide ou sans guillemets simples dans `.env` (le hash contient des `$`), puis `ytd up -d`.
- **web « unhealthy »** : `ytd logs web` (clé `APP_KEY` manquante, migration en échec…).
- Commandes artisan en prod : `ytd exec web php artisan <commande>` (voir §Commandes artisan).

## Documentation agent IA

`AGENTS.md` (règles + workflow), `.docs/SPEC.md` (spécifications techniques), `.docs/ROADMAP.md` (étapes).
