# YTD — technical spec

Single-user web UI around yt-dlp. No accounts; one shared password. Sections are referenced from ROADMAP as `§Name`.

## §Overview
Flow: login → paste URL/ID → **probe** (metadata + available formats) → choose options → **start** → job queued → progress via **SSE** → "Télécharger" button → file served.
Components: `web` (HTTP, FrankenPHP in prod), `worker` (`queue:work`, runs yt-dlp/ffmpeg), `scheduler` (`schedule:work`). Shared: SQLite DB, downloads dir, yt-dlp binary dir.
Light by design: no Redis/MySQL, no websockets, no JS framework.

## §Config
`config/ytd.php`, all from env:

| Key | Env | Default | Meaning |
|---|---|---|---|
| password_hash | YTD_PASSWORD_HASH | '' | bcrypt hash; empty → login always fails + log warning |
| storage_max_mb | YTD_STORAGE_MAX_MB | 5120 | total size of kept files |
| file_max_mb | YTD_FILE_MAX_MB | 2048 | max size of one file (independent of storage_max) |
| ephemeral_ttl | YTD_EPHEMERAL_TTL_MINUTES | 60 | lifetime of non-kept files (§Storage) |
| workers | YTD_WORKERS | 1 | number of worker processes/replicas (prod compose + dev supervisor `numprocs`) |
| job_timeout | YTD_JOB_TIMEOUT | 3600 | seconds; `DB_QUEUE_RETRY_AFTER` must be > this |
| ytdlp_bin | YTD_YTDLP_BIN | /usr/local/bin/yt-dlp | dev: symlink to `/opt/ytdlp/yt-dlp` (dir owned by sail, `-U` writes a temp file next to the binary); prod `/opt/ytdlp/yt-dlp` (shared volume, set in image env) |
| ytdlp_auto_update | YTD_YTDLP_AUTO_UPDATE | true | daily self-update (§YtDlpUpdate) |
| downloads_path | — | storage_path('app/downloads') | not env |

SQLite: set `journal_mode=wal`, `busy_timeout=5000` in `config/database.php` (concurrent web/worker writes). Session & cache drivers: `file` (keeps SQLite writes for jobs only).
Dev: `compose.dev.yaml` passes `YTD_WORKERS` to the container; supervisord `numprocs=%(ENV_YTD_WORKERS)s` (change → `sail up -d --force-recreate`).

## §Auth
- Middleware `EnsureAccessGranted` (alias `access`) on all routes except `GET/POST /login`. Checks `session('ytd.granted') === true`, else redirect `/login` (JSON/SSE → 401).
- `POST /login`: `Hash::check(input, config hash)`; on success `session()->regenerate()`, set flag, redirect intended. Throttle `5/min` per IP (`RateLimiter` in `LoginRequest`): only failed attempts count, cleared on success, error `auth.throttle` shown in the form. Generic error message. Granted session on `GET /login` → redirect `/`.
- Duration: `SESSION_LIFETIME=43200` (30 days, idle-based: each request refreshes it). `expire_on_close=false`. Prod: `SESSION_SECURE_COOKIE=true`.
- `POST /logout`: invalidate session. Button on the home page only.
- Command `ytd:password {--show}`: prompts password (hidden, min 8 chars, confirm), writes `YTD_PASSWORD_HASH='…'` into `.env` (replace or append; single quotes, hash contains `$`); `--show` only prints the hash (for prod env files).
- `TrustProxies`: trust all (`*`) — app is reachable only through host nginx.

## §Input
Accept: full URL (any site) or bare YouTube ID `^[A-Za-z0-9_-]{11}$` → `https://www.youtube.com/watch?v={id}`. Trim; must be `http(s)` URL after normalization, max 2048 chars. `--no-playlist` always (playlist URL with `v=` → that video only; pure playlist → error "playlists non supportées").
`App\Services\YtDlp\UrlNormalizer`: `normalize(input): ?string` (null = invalid) and `isPlaylistOnly(url): bool` (YouTube `list=` without `v=`, checked at validation); other sites' playlists are caught at probe (`_type: playlist`).

## §Probe
`YtDlp::probe(url): ProbeResult` → `yt-dlp -J --no-playlist --no-warnings -- {url}` (timeout 60s).
`ProbeResult` (readonly DTO): `extractor` (`extractor_key`), `id`, `title`, `thumbnail`, `duration`, `webpageUrl`, `isYoutube` (extractor_key === 'Youtube'), `heights` (distinct video heights available, desc), `formats` (list of `{id, height ?int, video bool (height known && vcodec ≠ none), audio bool (acodec ≠ none, missing → true), size ?int (filesize ?? filesize_approx)}`).
Stored in cache 15 min under token (ULID) so `start` never re-probes. Errors (unsupported URL, private video…) → mapped to a French message, raw stderr logged.
Classes in `App\Services\YtDlp\`: `YtDlpContract` (bound to `YtDlp` in `AppServiceProvider`), `YtDlp`, `ProbeResult::fromArray()`, `YtDlpException` (message = French, user-displayable). `ErrorMapper`: ordered regex → key table `ytd.errors.*` (add an error = one line + one translation); keys also `timeout`, `playlist`, `unknown` (fallback, also invalid JSON). `heights` excludes `vcodec: none` (audio, storyboards).

## §Options
YouTube only; other sites: no options, yt-dlp default format.
- `mode`: `video` | `audio`
- video: `height` ∈ `best` ∪ probe heights; `container` ∈ `mp4` (default) | `webm` | `mkv`
- audio: `audio_format` ∈ `mp3` (default) | `m4a` | `opus` | `flac` | `wav`; `audio_quality` ∈ `best` | `320` | `192` | `128` (kbps; ignored for flac/wav)
Validated by `App\Http\Requests\DownloadOptionsRequest` (`token` ULID + `options`): YouTube → `options.mode` required, other keys optional with defaults (`height` best, `container` mp4, `audio_format` mp3, `audio_quality` best), fields of the other mode excluded; non-YouTube → options ignored. Unknown/expired token → `ytd.errors.probe_expired`. Exposes `probe()` and `canonicalOptions()`.
Canonical options (`DownloadOptions::canonical(probe, input)`) = key-sorted assoc array with only relevant keys: video `{container, height (int|'best'), mode}`, audio `{audio_format, audio_quality?, mode}` (no `audio_quality` for flac/wav); non-YouTube → `[]`.
Probe cache: `App\Services\YtDlp\ProbeStore` (`put(probe): token`, `get(token): ?ProbeResult`, key `probe:{token}`, 15 min).

## §FormatMapping
`FormatSelector::args(ProbeResult, canonicalOptions, outputBase): list<string>` (pure, unit-tested; `file_max` injected from config; returns args without binary, `--` and URL; templates in constants `PROGRESS_TEMPLATE`, `FILEPATH_TEMPLATE`). Common args: `--no-playlist --newline --no-colors --no-mtime -o {dir}/{ulid}.%(ext)s --max-filesize {file_max}M --progress-template "download:YTDP %(progress.downloaded_bytes)s %(progress.total_bytes)s %(progress.total_bytes_estimate)s %(progress.speed)s %(progress.eta)s" --print after_move:YTDF %(filepath)s --no-quiet` (`--print` implies `--quiet`, which would hide progress and `[Merger]` lines).
- video, H=height (omit filter if best): `-f "bv*[height<=H]+ba/b[height<=H]" --merge-output-format {container}`; for mp4 add `-S "res,vcodec:h264,acodec:m4a"`, for webm `-S "res,vcodec:vp9,acodec:opus"` (`res` first, else codec outranks height: h264 360p picked over 1080p) (codecs the container accepts → plain remux, no re-encoding: old CPU); mkv accepts all, no `-S`.
- audio: `-f ba -x --audio-format {fmt} --audio-quality {q}K` (`best` → `0`; no `--audio-quality` for flac/wav). Quality `best` + m4a → `-f "ba[ext=m4a]/ba"`, + opus → `-f "ba[acodec=opus]/ba"` (native stream extracted without conversion).
- non-YouTube: no `-f`.
Never use `--recode-video` (CPU).

## §DataModel
Table `downloads` (model `Download`, ULID primary key):
`id`, `url`, `extractor`, `source_id`, `title`, `options` (json), `cache_key` (index), `status` (enum `DownloadStatus`: queued, running, processing, done, failed, cancelled), `cancel_requested` (bool), `progress` (float 0–100, nullable = indeterminate), `speed` (int B/s, null), `eta` (int s, null), `file_path` (relative to downloads_path), `file_name` (display name: sanitized title + ext), `size` (bigint), `ephemeral` (bool), `error` (string, French), `served_at`, `finished_at`, timestamps.
Terminal statuses: done, failed, cancelled.

## §Cache
`cache_key = sha1(extractor . ':' . source_id . ':' . json_encode(canonical options))`.
On start:
1. `done` row with same key and file present → return it (no job). Touch nothing else.
2. `queued|running|processing` row with same key → return it (attach to existing job).
3. else create row `queued`, dispatch `DownloadJob`.
`done` row whose file is missing → mark failed (`error`=expired) and go to 3.
Implementation: `App\Services\Downloads\CacheKey::for(probe, canonicalOptions)`; `DownloadLookup::reusable(key): ?Download` does cases 1–2 + missing file (`error` = `__('ytd.errors.expired')`, `file_path` null); case 3 (create + dispatch) is done by the start endpoint (§Routes). `Download::absolutePath()`/`fileExists()`; `DownloadStatus::active()`/`isTerminal()`; `DownloadFactory` states `running()`, `done(size)`, `failed(error)`.

## §Storage
Files: `{downloads_path}/{ulid}.{ext}`. Kept = `done && !ephemeral`.
After a job finishes with size S:
- `S > file_max` → delete file, status failed ("fichier trop volumineux"). (yt-dlp `--max-filesize` usually catches it earlier; this is the post-merge check.)
- `S > storage_max` → `ephemeral=true`; evict nothing. Deleted when served (after response sent, `defer()`/terminable) or after `ephemeral_ttl`.
- else: while `sum(kept sizes) > storage_max` → delete oldest kept (`finished_at` asc), excluding the new file; set their row status failed + `file_path=null` (or delete rows — keep rows, cheap, allow history).
Eviction runs in the job inside a `Cache::lock('ytd-storage')` (file lock) to avoid races between workers.
Pre-check before queueing (`StorageManager::exceedsFileMax(probe, options)`): YouTube video mode only (audio size after conversion unpredictable; `--max-filesize` + post-check cover it). Lower-bound estimate at the retained height (max probe height ≤ requested): min over known-size video formats of (combined size | video size + smallest known audio-only size); unknown → no reject; estimate > file_max → reject with `ytd.errors.too_large` (no job).
Implementation: `App\Services\Downloads\StorageManager`: `keptBytes()`; `admit(Download)` called at job end with `file_path`/`size` set — under the lock, applies the rules above and saves the final status itself (`done` + progress 100 + `finished_at` + `ephemeral`, or `failed` with `ytd.errors.too_large`); evicted rows get `error` = `ytd.errors.expired`. Prod: the cache lock dir must be shared between web and worker containers.

## §Job
`DownloadJob` on queue `downloads`, `$tries=1`, `$timeout=config job_timeout`, `failed()` sets status failed.
Run: status running → `YtDlp::download(url, args, onLine)` using `Process::start()` (Laravel facade, argv array, no timeout beyond job's) → parse stdout lines:
- `YTDP d t te sp eta` → progress = d/(t ?: te)*100 (null if both unknown); write to DB **at most once per second** (throttle in memory).
- `[Merger]`/`[ExtractAudio]` lines → status processing, progress null.
- `YTDF path` → final file path.
Every loop iteration (≤1s) reload `cancel_requested`; if true → `$process->stop()`, delete partial files `{ulid}.*`, status cancelled. (Web and worker are separate containers: **never** kill by PID.)
Exit ≠ 0 → failed, map stderr to French message (`ERROR: … Unsupported URL`, `Private video`, `File is larger than max-filesize`, `Sign in to confirm` → "YouTube bloque la requête, réessayez plus tard", default generic). Success → size, file_name, §Storage, status done.
Implementation: `DownloadJob(Download, ProbeResult)` (probe passed by the start endpoint, no re-probe), `failOnTimeout`; skips rows no longer `queued`; `cancel_requested` before start → cancelled without running. `YtDlpContract::download(url, args, onLine, shouldStop): bool` (false = stopped; throws `YtDlpException` on exit ≠ 0, stderr mapped with fallback `ytd.errors.download_failed`, logged): loop every `POLL_MILLISECONDS` (500, `Sleep` facade) calling `shouldStop` + `ensureNotTimedOut`; process timeout = `max(60, job_timeout - 30)` so yt-dlp is killed before the worker (→ `ytd.errors.download_timeout`). `ProgressParser::parse(line)` → `Progress(percent, speed, eta)` | `Processing` | `FileReady(path)` | null (`NA`/`None` → null). Exit 0 without `YTDF` (yt-dlp `--max-filesize` aborts with exit 0) → failed, last output lines mapped (`larger than max-filesize` → `ytd.errors.too_large`). Partial files `{ulid}.*` deleted on cancel **and** failure. Success → `file_path` = basename, `file_name` = `FileName::for(title, ext)` (forbidden/control chars removed, ≤150 chars, fallback `video`), `size`, then `StorageManager::admit()`. `failed()` → failed (`download_failed`) unless already terminal. Dev worker: `queue:listen --queue=downloads,default`.

## §Routes
All `access` middleware except login. JSON endpoints return French `message` on 4xx.
| Method | Path | Action |
|---|---|---|
| GET/POST | /login | form / attempt |
| POST | /logout | logout |
| GET | / | main page |
| POST | /probe | `{url}` → `{token, title, thumbnail, duration, isYoutube, heights}` |
| POST | /downloads | `{token, options}` → `{id, status}` (§Cache) — 201 or 200 if reused |
| GET | /downloads/{id}/events | SSE (§SSE) |
| POST | /downloads/{id}/cancel | set `cancel_requested` (if not terminal) |
| GET | /downloads/{id}/file | serve file as attachment with `file_name` (UTF-8 `filename*`); 410 if gone; ephemeral → delete after send, set `served_at` |
CSRF on all POST (token in `<meta name="csrf-token">`, JS sends `X-CSRF-TOKEN`).
Implementation: `ProbeController` (invokable, `ProbeRequest`: `url` required ≤2048, normalized via `UrlNormalizer`, invalid → `ytd.errors.invalid_url`, playlist-only → `ytd.errors.playlist`); `DownloadController@store|cancel|file`, `{download}` constrained by `whereUlid`. All JSON errors are 422 `ValidationException` (`message` + `errors.{field}`): yt-dlp probe error → `url`, pre-check → `options`. `store`: lookup + create run under `Cache::lock('ytd-start:{cache_key}')` (no duplicate job on double click), returns `{id, status}`. `cancel`: `queued` → `cancelled` at once (conditional UPDATE; the job also starts with a conditional `queued → running` UPDATE), active → `cancel_requested`, terminal → unchanged; always 200 `{id, status}`. `file`: only `done` with file present, else 410 `ytd.errors.expired`; sets `served_at`; ephemeral → `file_path` null (row stays `done`) and `deleteFileAfterSend()`.

## §SSE
`GET /downloads/{id}/events` → `response()->stream()` (or `response()->eventStream()` if available), headers `Content-Type: text/event-stream`, `Cache-Control: no-cache`, `X-Accel-Buffering: no`.
- Call `session()->save()` then stop using session before looping (don't hold session/locks).
- Loop: every 1s re-read row (fresh query); if changed send `event: progress` `data: {status, progress, speed, eta, error}`; send `: ping` comment every 15s; on terminal status send final event (`done` includes `downloadUrl`) and close.
- Hard cap 120s per connection then close; browser `EventSource` auto-reconnects (send `retry: 2000`). Stop when `connection_aborted()`.
- Implementation: `DownloadEventsController` (invokable, `response()->stream()`: `eventStream()` can't send `retry:`/comments). Config `ytd.sse.{max_seconds=120, interval=1, ping_seconds=15}` (not env); waits via `Sleep` (faked in tests). First tick always sends `progress`; ping only after `ping_seconds` without message. Terminal event named after status (`done`/`failed`/`cancelled`), same payload; `done` adds `downloadUrl`, `fileName`, `size`. Row deleted → close.
- Each open stream holds one PHP thread: FrankenPHP `num_threads` sized accordingly (§Docker). Dev: `PHP_CLI_SERVER_WORKERS=4`.

## §Frontend
Layout `resources/views/layouts/app.blade.php` (Vite `app.css`, `app.js`), mobile-first, single column, max-w-xl. Pages `@extends('layouts.app')`, fill `@section('content')`, set `@section('page', '<name>')` (→ `body[data-page]`), optional `$title`. CSRF token in `<meta name="csrf-token">`.
Pages: `auth/login.blade.php`, `home.blade.php` (components in `resources/views/components/`).
Home states (one page, JS toggles sections via `hidden`): input → probing (spinner) → preview (thumbnail, title, duration, options form; options hidden if `!isYoutube`, show "format par défaut") → progress (bar, %, speed, ETA, status label, Annuler) → done ("Télécharger" button + "Nouveau téléchargement") / error (message + retry).
Audio/video toggle shows matching option fields. Height select filled from probe `heights`.
JS modules: `resources/js/app.js` (entry, init by `data-page`), `lib/http.js` (fetch JSON + CSRF + 401 → reload), `pages/home.js`, `lib/progress.js` (EventSource wrapper; closes on terminal). Last active download id kept in `sessionStorage` to resume progress after reload.
Accessibility: labels, `aria-live` on status, progress `role=progressbar` with `aria-valuenow`. Focus follows the state: element `[data-focus~="<state>"]` focused by `setState()` (URL field, probing status, preview title `tabindex=-1`, Annuler, download link, Réessayer); download link / retry `aria-describedby` the file / error text. Keyboard focus ring = `focus-ring` utility (`@utility` in `app.css`). `motion-reduce:` disables spinner, pulse and bar transition. JS error messages: 422 → server field message, other HTTP status → `labels.server` (with code; Laravel's own messages are English), fetch failure → `labels.network`; cancel failure shown in `[data-cancel-error]`.
Error pages: `resources/views/errors/minimal.blade.php` overrides Laravel's error layout (extends `layouts.app`, code + message + "Retour à l'accueil"); Laravel's English titles (404, 419, 500…) translated in `lang/fr.json`; `errors/410` shows the abort message (`ytd.errors.expired`), `errors/4xx`/`5xx` cover other codes (`ytd.http_errors.*`).
Implementation: `home.blade.php` root `[data-home]` (`data-probe-url`, `data-downloads-url`, `data-labels` = JSON of `ytd.home.js`), components `components/home/{url-form,preview,progress,result}` + `components/button`; each block has `data-states="<states where visible>"` (URL form stays visible in input/probing/preview). Option values from `DownloadOptions` constants; quality hidden for `data-lossless` formats. `pages/home.js` `initHome(root, {storage, post, watch, reload})` (deps injectable for tests); `lib/format.js` (bytes/speed via `Intl` units, duration `m:ss`, percent). sessionStorage `ytd.download` = `{id, title, thumbnail, url}`, kept until "Nouveau téléchargement"; stream refused (404/401 → `EventSource` CLOSED) → forget + reload. Retry: back to preview with same options (probe in memory) else URL field pre-filled. `lib/http.js` reloads on 401 and 419. Tailwind scans only `resources/views` and `resources/js` (`source(none)`).

## §Theme
Tailwind v4: tokens in `resources/css/app.css` `@theme`: `--color-primary`, `--color-primary-hover`, `--color-primary-contrast`, `--color-surface`, `--color-surface-alt`, `--color-border`, `--color-text`, `--color-muted`, `--color-success`, `--color-danger`, `--color-warning`. Dark-ish neutral default theme, soft red primary, system font stack (no web fonts). WCAG AA: `primary-contrast` on `primary`/`primary-hover` ≥ 4.5:1, text/muted ≥ 4.5:1 on surfaces, `border` ≥ 3:1 on both surfaces (enforced by `tests/Unit/Ui/ThemeContrastTest.php`). Changing these values must restyle the whole app.

## §YtDlpUpdate
Command `ytd:update-ytdlp` → `{bin} -U`; log version before/after. Scheduled daily 04:00 if `ytdlp_auto_update`, `withoutOverlapping()`. Prod: binary lives on shared volume `/opt/ytdlp` (mounted in web, worker, scheduler) so one update serves all; entrypoint copies the image's bundled binary there if missing. Also exposes current version in footer (cached 1h).
Implementation: `YtDlpContract::version(): ?string` (`--version`, null on failure) and `selfUpdate(): string` (`-U`, timeout 120 s; exit ≠ 0 — e.g. 100 when the dir is not writable — → logged + `YtDlpException` `ytd.update_command.failed`). `UpdateYtDlpCommand` logs `{before, after}`, prints updated/up-to-date, always forgets the cached version. `YtDlpVersion::current()` = `Cache::remember('ytd.ytdlp_version', 3600)`. Footer via view composer on `layouts.app`, only for a granted session (hidden on login). Schedule: `dailyAt('04:00')->timezone('Europe/Paris')->withoutOverlapping()->when(config ytdlp_auto_update)`.

## §Cleanup
Command `ytd:cleanup`, scheduled every 15 min:
- ephemeral files past TTL or served → delete;
- rows `queued|running|processing` not updated for > job_timeout + 5 min → failed ("interrompu"), delete partials;
- files in downloads dir without a matching active/kept row → delete;
- rows older than 30 days in terminal state without file → delete.
Implementation: `App\Console\Commands\CleanupCommand` (logic in the command, prints a French summary), schedule in `routes/console.php` (`everyFifteenMinutes()->withoutOverlapping()`). Ephemeral rule: `done && ephemeral && (served_at || finished_at < now - ttl)` → file deleted, row failed `ytd.errors.expired`, `file_path` null. Stale: `updated_at` older than job_timeout + 300 s → failed `ytd.errors.interrupted`. Orphans: files listed **before** querying rows; kept = `{id}.*` of active rows + `file_path` of `done` rows (incl. unexpired ephemeral); dotfiles ignored. History: terminal, `file_path` null, `created_at` > 30 days (constant).

## §Docker
Dev: Sail, `compose.dev.yaml` (project `ytd-dev`, selected by `SAIL_FILES=compose.dev.yaml` in `.env`), image from `.docker/dev/` (Sail 8.6 runtime + yt-dlp + deno + supervisor programs queue/scheduler). Do not change Sail beyond `.docker/dev/`.
Prod (`.docker/prod/`, root `compose.yaml` → plain `docker compose …`):
- `Dockerfile` multi-stage: `node` stage → `npm ci && npm run build`; `composer` stage → `composer install --no-dev -o`; final `dunglas/frankenphp` (PHP ≥ 8.4, match dev minor if image exists) + `install-php-extensions pdo_sqlite pcntl intl opcache zip` + ffmpeg + python3 + yt-dlp binary + deno. Non-root user.
- One image, 3 services: `web` (frankenphp, `Caddyfile`: HTTP only on :8080, `num_threads` ~8, `php_server`), `worker` (`php artisan queue:work --queue=downloads --tries=1 --timeout=${YTD_JOB_TIMEOUT}`, `deploy.replicas: ${YTD_WORKERS:-1}`), `scheduler` (`php artisan schedule:work`). `restart: unless-stopped`.
- Volumes: `ytd-storage` (whole `storage/`: downloads + sessions + file cache/locks shared by all containers), `ytd-db` (`/app/database/sqlite`, `DB_DATABASE=/app/database/sqlite/database.sqlite`; not `database/`, which would hide new migrations), `ytd-ytdlp` (/opt/ytdlp).
- Entrypoint (all services): create storage dirs, seed yt-dlp volume (atomic copy from `/usr/local/share/ytdlp`), `artisan optimize`; web only (`$1 = frankenphp`): create SQLite file + `migrate --force`. Worker/scheduler `depends_on` web healthy.
- Port bound to `127.0.0.1:${YTD_PORT:-8850}` (container listens on 8080) only (host nginx proxies). Env via `.env` file (`env_file`, path overridable by `YTD_ENV_FILE` for the smoke test); template `.env.production.example` (`LOG_CHANNEL=stderr`, `SESSION_SECURE_COOKIE=true`).
- Healthcheck on web: `GET /up` (base image HEALTHCHECK disabled).
Implementation: base `dunglas/frankenphp:1-php8.6-trixie` (+ mbstring), ffmpeg/python3 from apt, deno copied from `denoland/deno:bin`, user `ytd` (uid 1000), `num_threads 8`, `admin off`, no `encode` (host nginx compresses). Worker `--queue=downloads,default`. `.docker/prod/smoke-test.sh`: isolated compose project `ytd-smoke` on port 18080, temp env (random key, known password), checks `/up`, login → `/`, yt-dlp/ffmpeg/deno in worker, all services running, then `down -v`.

## §NginxHost
Documented in README (not in repo config): `proxy_pass http://127.0.0.1:8850` (= `YTD_PORT`), forward `Host`, `X-Forwarded-For/Proto`; for `location ~ ^/downloads/.+/events$`: `proxy_buffering off; proxy_cache off; proxy_read_timeout 300s; proxy_http_version 1.1; proxy_set_header Connection "";`. `proxy_read_timeout` high and `proxy_max_temp_file_size 0` for `/file`. TLS handled by host.

## §Testing
Tools: Pest 5 (PHP), Vitest + jsdom (JS). Rules in AGENTS.md §Tests.
- `YtDlp` bound in container via interface `YtDlpContract`; tests use `Tests\Fakes\FakeYtDlp` (`withFixture('youtube'|'instagram')`, `failing(msg)`, `probedUrls`, `downloads` (url+args), `scriptDownload(lines, size, ext)` (lines may be Closures, `{file}` placeholder), `failDownload(msg)`; canned probe JSON fixtures in `tests/Fixtures/ytdlp/`, scripted progress lines, creates a dummy file). `YtDlp` itself tested with `Process::fake()` (assert argv).
- Feature tests bind `FakeYtDlp::withFixture()` by default (`tests/Pest.php`); Feature + Unit call `Process::preventStrayProcesses()` (no real binary ever). Fake also has `installedVersion`, `updatedVersion`, `updateFails`, `updateCalls`.
- `Queue::fake()` for start endpoint; run job synchronously in job tests with temp downloads dir (`Storage::fake` or config override).
- `tests/Unit` also extends `TestCase` (app booted for `__()`/facades), without `RefreshDatabase`.
- SQLite in-memory (`phpunit.xml`), `RefreshDatabase` on Feature tests.
- SSE: config key for loop cap/interval so tests run one iteration.
- JS: `tests/js/` mirrors `resources/js/` (`lib/http.test.js`, `lib/progress.test.js`, `pages/home.test.js`).
