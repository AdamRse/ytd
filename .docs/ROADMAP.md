# YTD — roadmap

One phase per conversation, steps in order: one planning form for the whole phase, then steps chained with one commit each; user check-in only after long features or at agreed points (see AGENTS.md §Workflow). Each step: **Read** = SPEC sections + files to read first. Check the box when done (Pest + Vitest green). Tests listed per step are the minimum (AGENTS.md §Tests).
Already done (setup): Laravel 13 + Sail (`.docker/dev/`, yt-dlp + deno + queue/scheduler supervisor programs), `.env`/`.env.example` with `YTD_*` keys, SQLite, Pest 5 (`tests/Pest.php`), Vitest + jsdom (`vitest.config.js`, `tests/js/`). Example tests are placeholders: delete them once real tests exist.

## Phase 1 — Foundation
- [x] **1.1 Config & base** — Read: §Config, §Theme, §Frontend (layout only). Create `config/ytd.php`; SQLite WAL/busy_timeout; `lang/fr/` (`ytd.php` for app strings, copy needed framework files: validation, auth, passwords, pagination); theme tokens in `app.css`; `layouts/app.blade.php`; remove `welcome.blade.php` + its route; `downloads` dir + `.gitignore`; dev supervisor `numprocs` for queue from `YTD_WORKERS`. Verify `sail up`, `yt-dlp --version` in container. Tests: config values from env, SQLite pragmas applied, locale `fr`, layout renders.
- [x] **1.2 Auth** — Read: §Auth, §Routes. Middleware, login view/controller, throttle, logout, `ytd:password` command, TrustProxies. Tests: login ok/ko/throttled, guard redirect + 401 JSON, command writes `.env`.

## Phase 2 — yt-dlp core
- [x] **2.1 YtDlp service & probe** — Read: §Input, §Probe, §Testing. `YtDlpContract`, `YtDlp` (Process facade, argv), `ProbeResult` DTO, `UrlNormalizer`, error→French message mapper, `FakeYtDlp` + fixtures (YouTube JSON, Instagram-like JSON). Tests: URL normalizer dataset (URLs, bare IDs, invalid), probe argv via `Process::fake()`, JSON→DTO mapping, error mapping dataset.
- [x] **2.2 Format selection** — Read: §Options, §FormatMapping. `FormatSelector`, options canonicalization, `DownloadOptionsRequest` rules. Unit tests for every mode/combination + non-YouTube.

## Phase 3 — Downloads
- [x] **3.1 Model & cache** — Read: §DataModel, §Cache. Migration, `Download` model (ULID, casts), `DownloadStatus` enum, `CacheKey`, lookup service. Tests for the 3 cache cases + missing file.
- [x] **3.2 Storage manager** — Read: §Storage. `StorageManager` (kept total, eviction with lock, ephemeral, file_max check, pre-check from estimates). Unit tests: eviction order, oversize single file evicts nothing, new file never evicted.
- [x] **3.3 Download job** — Read: §Job, §Storage, §Testing. `DownloadJob`, progress line parser (separate class, unit-tested), throttled DB writes, cancellation polling, error mapping. Tests with `FakeYtDlp`.
- [x] **3.4 Endpoints** — Read: §Routes, §Probe, §Cache, §Storage (pre-check). `POST /probe`, `POST /downloads`, `POST /downloads/{id}/cancel`, `GET /downloads/{id}/file` (ephemeral delete after send). Feature tests.

## Phase 4 — UI & progress
- [x] **4.1 SSE** — Read: §SSE, §Routes. Events endpoint. Feature test (stream content for a terminal row; use small loop cap via config in tests).
- [x] **4.2 Home page** — Read: §Frontend, §Theme, §Options, §Routes. Blade views/components + JS modules (no inline JS). States, option toggles, EventSource progress, cancel, download button, resume via `sessionStorage`. Tests: Vitest for `lib/http.js` (CSRF header, 401 reload), `lib/progress.js` (fake EventSource: progress/terminal/close), `pages/home.js` (state transitions, option toggles on fixture HTML); Pest: page renders for granted session, `data-*` hooks present, no inline `<script>`/`on*=`. Agent verification: real YouTube + one non-YouTube URL through the HTTP endpoints with `curl` (probe → start → SSE → file), built assets served (`sail npm run build`).

## Phase 5 — Maintenance
- [x] **5.1 Cleanup** — Read: §Cleanup, §Storage. `ytd:cleanup` + schedule. Tests: one per cleanup rule + schedule registered.
- [x] **5.2 yt-dlp auto-update** — Read: §YtDlpUpdate. Command, schedule, version in footer. Tests with `Process::fake()`, schedule registered.

## Phase 6 — Production
- [x] **6.1 Prod image** — Read: §Docker, §SSE (threads). `.docker/prod/{Dockerfile,Caddyfile,entrypoint.sh}`, `compose.prod.yaml`, `.dockerignore`, `.env.production.example`. Verify locally: build, up, login, one download, SSE through `curl -N`. Tests: `.docker/prod/smoke-test.sh` (build, up, `/up` 200, login 200, yt-dlp/ffmpeg/deno present in worker, down) — run it.
- [x] **6.2 README** — Read: §Docker, §NginxHost, §Auth (password command), current `README.md`. Complete the "Production" section: install, `.env`, password, host nginx vhost (with SSE location), update procedure (git pull, rebuild, restart), backups (volumes), troubleshooting (YouTube blocks → yt-dlp update). French.

## Phase 7 — Polish
- [ ] **7.1 Review** — Read: AGENTS.md conventions, `git diff` of whole project vs setup commit. Check: no hardcoded UI strings, no raw colors, no inline JS, `env()` only in config, mobile layout, error paths, a11y. Fix findings.

## Ideas (not planned, ask user before doing)
- List of cached files page (re-download / delete, disk usage).
- Subtitles download / embed (`--write-subs --embed-subs`).
- Thumbnail + metadata embedding for audio (`--embed-thumbnail --embed-metadata`).
- Cookies file support (`--cookies`) for age-restricted/blocked videos.
- Playlist support.
- End-to-end browser tests (Pest browser plugin / Playwright; adds Chromium to dev image).
