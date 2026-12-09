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

> À compléter (roadmap étape 6.2) : image FrankenPHP, `compose.prod.yaml`, configuration du nginx de l'hôte (dont SSE), mise à jour, sauvegardes.

## Documentation agent IA

`AGENTS.md` (règles + workflow), `.docs/SPEC.md` (spécifications techniques), `.docs/ROADMAP.md` (étapes).
