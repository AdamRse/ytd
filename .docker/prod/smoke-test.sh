#!/usr/bin/env bash
# Test de fumée de l'image de production : build, démarrage, santé, connexion, outils du worker, arrêt.
# Usage (depuis n'importe où) : .docker/prod/smoke-test.sh
# Projet compose isolé (ytd-smoke), volumes supprimés à la fin ; port YTD_SMOKE_PORT (défaut 18080).
set -euo pipefail

cd "$(dirname "$0")/../.."

PROJECT=ytd-smoke
PORT="${YTD_SMOKE_PORT:-18080}"
PASSWORD='smoke-test-password'
BASE="http://127.0.0.1:${PORT}"
WORKDIR="$(mktemp -d)"
ENV_FILE="${WORKDIR}/env"
JAR="${WORKDIR}/cookies"

compose() {
    YTD_ENV_FILE="$ENV_FILE" docker compose -p "$PROJECT" -f compose.prod.yaml --env-file "$ENV_FILE" "$@"
}

cleanup() {
    status=$?
    if [ "$status" -ne 0 ] && [ -f "$ENV_FILE" ]; then
        echo "--- logs ---"
        compose logs --tail=50 || true
    fi
    [ -f "$ENV_FILE" ] && compose down -v --remove-orphans >/dev/null 2>&1 || true
    rm -rf "$WORKDIR"
    [ "$status" -eq 0 ] && echo "OK : test de fumée réussi" || echo "ÉCHEC : test de fumée (code $status)"
}
trap cleanup EXIT

fail() { echo "ÉCHEC : $*" >&2; exit 1; }
step() { echo "==> $*"; }

step "Build de l'image"
cp .env.production.example "$ENV_FILE"
compose build

step "Fichier d'environnement de test"
key=$(docker run --rm --entrypoint php ytd/app:latest -r 'echo "base64:".base64_encode(random_bytes(32));')
hash=$(docker run --rm --entrypoint php ytd/app:latest -r "echo password_hash('${PASSWORD}', PASSWORD_BCRYPT);")
sed -i \
    -e "s|^APP_KEY=.*|APP_KEY=${key}|" \
    -e "s|^APP_URL=.*|APP_URL=${BASE}|" \
    -e "s|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=false|" \
    -e "s|^YTD_PORT=.*|YTD_PORT=${PORT}|" \
    -e "s|^YTD_PASSWORD_HASH=.*|YTD_PASSWORD_HASH='${hash}'|" \
    "$ENV_FILE"

step "Démarrage (web, worker, scheduler)"
compose up -d --wait --wait-timeout 120

step "GET /up → 200"
code=$(curl -s -o /dev/null -w '%{http_code}' "${BASE}/up")
[ "$code" = 200 ] || fail "/up a répondu $code"

step "GET /login → 200"
page=$(curl -s -c "$JAR" -b "$JAR" -w '\n%{http_code}' "${BASE}/login")
[ "$(tail -n1 <<<"$page")" = 200 ] || fail "/login a répondu $(tail -n1 <<<"$page")"
token=$(grep -o 'name="_token" value="[^"]*"' <<<"$page" | head -n1 | sed 's/.*value="//;s/"$//')
[ -n "$token" ] || fail "jeton CSRF introuvable sur /login"

step "POST /login (bon mot de passe) → redirection vers /"
location=$(curl -s -o /dev/null -c "$JAR" -b "$JAR" -w '%{http_code} %{redirect_url}' \
    --data-urlencode "_token=${token}" --data-urlencode "password=${PASSWORD}" "${BASE}/login")
[ "$location" = "302 ${BASE}/" ] || fail "connexion : réponse « $location »"

step "GET / connecté → 200"
code=$(curl -s -o /dev/null -c "$JAR" -b "$JAR" -w '%{http_code}' "${BASE}/")
[ "$code" = 200 ] || fail "/ a répondu $code"

step "Outils présents dans le worker"
compose exec -T worker sh -c '/opt/ytdlp/yt-dlp --version && ffmpeg -version | head -n1 && deno --version | head -n1' \
    || fail "yt-dlp, ffmpeg ou deno manquant dans le worker"

step "Services toujours actifs"
running=$(compose ps --status running --services | sort | tr '\n' ' ')
[ "$running" = "scheduler web worker " ] || fail "services actifs : $running"
