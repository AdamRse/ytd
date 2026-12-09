# YTD — agent instructions

Web UI for yt-dlp. Laravel 13, Blade, Tailwind v4, vanilla JS, SQLite, database queue, SSE. Dev via Laravel Sail; prod via FrankenPHP image behind host nginx. Target host: old, low-power server → keep everything light.

**These rules apply to every request, even if the user does not mention them. Never start a roadmap phase or step on your own initiative.**

## Workflow (mandatory)
- **One conversation = one roadmap phase** (all its steps, in order). You have no memory of previous conversations; the repo is the only source of truth.
- Start of conversation: read `.docs/ROADMAP.md` → take the first phase with unchecked steps (or the one the user names). Create a git branch from up-to-date `main`: `phase/<n>-<short-slug>` (e.g. `phase/2-ytdlp-core`). Never code on `main`.
- Goal: save tokens and user round-trips. Work autonomously through the phase; ask only when it matters.
- **1. Phase planning (once, before any code):**
  1. Read only the `.docs/SPEC.md` sections listed in the phase's steps (`§Name`), the files listed, and files you are about to modify. No broad exploration; use targeted search (grep).
  2. Plan the **whole phase** (no file edits yet): per step, files to create/modify, classes/methods, tests; global open points. Estimate the phase size: if it fits in one go, do it all; if too big, propose in the form where to pause for a user check-in (or a split).
  3. **One single form for the whole phase** (AskUserQuestion tool, mandatory): every open point of every step as a question with suggested options, recommended one first (`(Recommended)`). Group questions; no per-step or per-batch forms. Code only once everything is decided.
- **2. Implementation, step by step, without waiting between steps:**
  1. Implement + tests. Then `sail artisan test` and `sail npm run test:js` green, `sail bin pint --dirty` run.
  2. Check the step box in `.docs/ROADMAP.md`. If implementation deviates from SPEC, update `.docs/SPEC.md` (concise) — later steps and agents rely on it. Every new/changed artisan command useful to the user (e.g. `ytd:*`) must be listed in `README.md` §Commandes artisan.
  3. **Verify it yourself, never ask the user to check manually**: beyond automated tests, exercise the feature in the running dev environment (`sail artisan …`, `curl` against `http://localhost` with a cookie jar for the session, real yt-dlp download through the queue, SSE with `curl -N`, `sail artisan tinker` for DB state). Fix what fails.
  4. **Commit right away** on the phase branch (one commit per feature/step, even when chaining several without user feedback), then continue with the next step.
- **Mid-phase form**: only on a critical doubt, a conflict between instructions (AGENTS.md / SPEC / ROADMAP / user answers), or an unforeseen decision that changes the plan. Otherwise decide sensibly and mention it in the report.
- **Reporting**: no report/wait after short steps. Give a 3-5 line summary (what was done, what you verified + results, decisions taken alone) and **wait for the user's go** only after a long feature (or at a check-in point agreed in the form), and at the end of the phase.
- Never go beyond the current phase.
- Git (messages in French):
  - Commit after each feature/step on the phase branch (e.g. `Étape 2.1 : service YtDlp et probe`). The user can review commits afterwards.
  - End of phase (all steps done, verified and committed) → `git push -u origin <phase branch>`, then final report. Never push to `main`, never merge.

## Commands (never install anything on the host; everything runs in containers)
- `./vendor/bin/sail up -d` (needs `SAIL_FILES=compose.dev.yaml` in `.env`; plain `docker compose` at the root targets prod) / `sail down` (alias `sail` = `./vendor/bin/sail`)
- `sail artisan …`, `sail composer …`, `sail npm …`, `sail npm run dev` (Vite HMR)
- `sail artisan test [--filter=X]`, `sail npm run test:js`, `sail bin pint --dirty`
- `sail shell` → `yt-dlp …` available in the dev container. Queue worker (`queue:listen`) and scheduler (`schedule:work`) run automatically via supervisord in the dev container (`.docker/dev/supervisord.conf`).
- After editing `.docker/dev/*`: `sail build --no-cache && sail up -d`.
- Use `sail …` (runs as `sail` user), not `docker exec` (runs as root → root-owned files).

## File layout
- Non-Laravel project files go in dot-directories: docs → `.docs/`, Docker files (Dockerfiles, Caddyfile, entrypoints, scripts) → `.docker/<dev|prod>/`.
- Repo root: only Laravel's standard files, `AGENTS.md`, `CLAUDE.md`, `README.md`, and compose files (`compose.yaml` prod, `compose.dev.yaml` dev, selected by Sail via `SAIL_FILES` in `.env`).

## Conventions
- **English**: identifiers, tables, columns, routes. **French**: UI text, user-facing messages, code comments, commit messages. UI text always via `__()` with keys in `lang/fr/*.php` (no hardcoded UI strings).
- Laravel idioms first (Eloquent, Form Requests, Policies, Events, Queues…, as needed) rather than custom equivalents.
- No over-engineering: weigh pros/cons, decide and justify briefly (in the plan or final summary); critical doubt → ask the user.
- Design for evolution without speculative genericity: no abstraction, interface or option without a current need (exception: `YtDlpContract`, needed for tests).
- PHP: strict types, typed properties/returns, constructor injection, `final` classes by default, small single-purpose classes. Follow Laravel conventions; Pint default preset.
- Config only via `config/ytd.php` (reads `YTD_*` env). Never call `env()` outside `config/`.
- JS: vanilla ES modules in `resources/js/`, bundled by Vite. **No inline `<script>`, no `on*=` attributes, no JS in Blade.** Views expose data via `data-*` attributes; JS binds on `DOMContentLoaded` by selector. Modules export pure functions/classes so they are testable without the page.
- CSS: Tailwind utility classes. Colors only through theme tokens (`bg-primary`, `text-muted`…) defined in `resources/css/app.css` `@theme` — never raw palette colors (`bg-blue-500`) or hex in views.
- Never shell out with string concatenation: use Laravel's `Illuminate\Support\Facades\Process` with an argv array (fakeable with `Process::fake()`). Always pass `--` before user URLs to yt-dlp.
- All yt-dlp access goes through `App\Services\YtDlp\YtDlp` (mockable in tests; tests never call the real binary or network).

## Tests (mandatory)
Every step ships tests for all new/changed behavior; a step without tests is not done. The plan lists the planned tests. Write them alongside the code.
- **PHP: Pest 5** (`it()`/`test()` + `expect()`, Laravel plugin). No PHPUnit class-style tests.
  - `tests/Feature/`: one file per controller/command/job (`RefreshDatabase` auto-applied via `tests/Pest.php`, in-memory SQLite). Cover happy path, validation, auth guard (redirect / 401), error cases.
  - `tests/Unit/`: pure logic (format selector, cache key, eviction, progress parser, URL normalizer). Use datasets (`->with([...])`) for combinations.
  - Views: feature tests asserting status, key texts and `data-*` hooks.
  - Fakes: `Queue::fake()`, `Storage::fake()`, `Process::fake()`, `FakeYtDlp` (§Testing in SPEC). No network, no real yt-dlp.
- **JS: Vitest + jsdom**, files `tests/js/**/*.test.js` (config `vitest.config.js`). Test JS modules in isolation: mock `fetch` (`vi.stubGlobal`), fake `EventSource` class, fixture HTML via `document.body.innerHTML`.
- Run the full suites before finishing. Never delete, skip or weaken an existing test to make it pass; if a test is wrong, explain why to the user.
