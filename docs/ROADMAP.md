# YTD — roadmap

One step per conversation (see AGENTS.md §Workflow). Each step: **Read** = SPEC sections + files to read first. Check the box when done (tests green).
Already done (setup): Laravel 13 + Sail (`docker/dev/`, yt-dlp + deno + queue/scheduler supervisor programs), `.env`/`.env.example` with `YTD_*` keys, SQLite.

## Phase 1 — Foundation
- [ ] **1.1 Config & base** — Read: §Config, §Theme, §Frontend (layout only). Create `config/ytd.php`; SQLite WAL/busy_timeout; `lang/fr/` (`ytd.php` for app strings, copy needed framework files: validation, auth, passwords, pagination); theme tokens in `app.css`; `layouts/app.blade.php`; remove `welcome.blade.php` + its route; `downloads` dir + `.gitignore`; dev supervisor `numprocs` for queue from `YTD_WORKERS`. Verify `sail up`, `yt-dlp --version` in container.
- [ ] **1.2 Auth** — Read: §Auth, §Routes. Middleware, login view/controller, throttle, logout, `ytd:password` command, TrustProxies. Tests: login ok/ko/throttled, guard redirect + 401 JSON, command writes `.env`.

## Phase 2 — yt-dlp core
- [ ] **2.1 YtDlp service & probe** — Read: §Input, §Probe, §Testing. `YtDlpContract`, `YtDlp` (Process argv), `ProbeResult` DTO, `UrlNormalizer`, error→French message mapper, `FakeYtDlp` + fixtures (YouTube JSON, Instagram-like JSON). Unit tests.
- [ ] **2.2 Format selection** — Read: §Options, §FormatMapping. `FormatSelector`, options canonicalization, `DownloadOptionsRequest` rules. Unit tests for every mode/combination + non-YouTube.

## Phase 3 — Downloads
- [ ] **3.1 Model & cache** — Read: §DataModel, §Cache. Migration, `Download` model (ULID, casts), `DownloadStatus` enum, `CacheKey`, lookup service. Tests for the 3 cache cases + missing file.
- [ ] **3.2 Storage manager** — Read: §Storage. `StorageManager` (kept total, eviction with lock, ephemeral, file_max check, pre-check from estimates). Unit tests: eviction order, oversize single file evicts nothing, new file never evicted.
- [ ] **3.3 Download job** — Read: §Job, §Storage, §Testing. `DownloadJob`, progress line parser (separate class, unit-tested), throttled DB writes, cancellation polling, error mapping. Tests with `FakeYtDlp`.
- [ ] **3.4 Endpoints** — Read: §Routes, §Probe, §Cache, §Storage (pre-check). `POST /probe`, `POST /downloads`, `POST /downloads/{id}/cancel`, `GET /downloads/{id}/file` (ephemeral delete after send). Feature tests.

## Phase 4 — UI & progress
- [ ] **4.1 SSE** — Read: §SSE, §Routes. Events endpoint. Feature test (stream content for a terminal row; use small loop cap via config in tests).
- [ ] **4.2 Home page** — Read: §Frontend, §Theme, §Options, §Routes. Blade views/components + JS modules (no inline JS). States, option toggles, EventSource progress, cancel, download button, resume via `sessionStorage`. Manual check in browser with real YouTube + one non-YouTube URL.

## Phase 5 — Maintenance
- [ ] **5.1 Cleanup** — Read: §Cleanup, §Storage. `ytd:cleanup` + schedule. Tests.
- [ ] **5.2 yt-dlp auto-update** — Read: §YtDlpUpdate. Command, schedule, version in footer. Test with fake process.

## Phase 6 — Production
- [ ] **6.1 Prod image** — Read: §Docker, §SSE (threads). `docker/prod/{Dockerfile,Caddyfile,entrypoint.sh}`, `compose.prod.yaml`, `.dockerignore`, `.env.production.example`. Verify locally: build, up, login, one download, SSE through `curl -N`.
- [ ] **6.2 README** — Read: §Docker, §NginxHost, §Auth (password command), current `README.md`. Complete the "Production" section: install, `.env`, password, host nginx vhost (with SSE location), update procedure (git pull, rebuild, restart), backups (volumes), troubleshooting (YouTube blocks → yt-dlp update). French.

## Phase 7 — Polish
- [ ] **7.1 Review** — Read: AGENTS.md conventions, `git diff` of whole project vs setup commit. Check: no hardcoded UI strings, no raw colors, no inline JS, `env()` only in config, mobile layout, error paths, a11y. Fix findings.

## Ideas (not planned, ask user before doing)
- List of cached files page (re-download / delete, disk usage).
- Subtitles download / embed (`--write-subs --embed-subs`).
- Thumbnail + metadata embedding for audio (`--embed-thumbnail --embed-metadata`).
- Cookies file support (`--cookies`) for age-restricted/blocked videos.
- Playlist support.
