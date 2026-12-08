# YTD — agent instructions

Web UI for yt-dlp. Laravel 13, Blade, Tailwind v4, vanilla JS, SQLite, database queue, SSE. Dev via Laravel Sail; prod via FrankenPHP image behind host nginx. Target host: old, low-power server → keep everything light.

## Workflow (mandatory)
- **One conversation = one roadmap step.** You have no memory of previous conversations; the repo is the only source of truth.
- Start of conversation, read in this order, nothing more unless needed:
  1. `docs/ROADMAP.md` → take the first unchecked step (or the one the user names).
  2. Only the `docs/SPEC.md` sections listed in that step (`§Name`).
  3. Only the files listed in that step + files you are about to modify.
- Do not explore the codebase broadly; use targeted search (grep) instead of reading whole directories.
- **Before any code** (no file edits until all 3 are done):
  1. Plan: list the files to create/modify, the classes/methods, tests, and open points.
  2. Ask the user via a form (AskUserQuestion tool): every open point as a question with suggested options, recommended one first. Show the plan summary in the questions where useful.
  3. Once everything is decided: create a new git branch from up-to-date `main`: `step/<n.n>-<short-slug>` (e.g. `step/1.2-auth`). Never code on `main`.
- End of step:
  1. `sail artisan test` green, `sail bin pint --dirty` run.
  2. Check the step box in `docs/ROADMAP.md`. If implementation deviates from SPEC, update `docs/SPEC.md` (concise) — the next agent relies on it.
  3. Give the user a 3-5 line summary + how to manually check it.
  4. Do not commit unless the user asks.
- If a step is too big, propose splitting it in the form. Do not start the next step.

## Commands (never install anything on the host; everything runs in containers)
- `./vendor/bin/sail up -d` / `sail down` (alias `sail` = `./vendor/bin/sail`)
- `sail artisan …`, `sail composer …`, `sail npm …`, `sail npm run dev` (Vite HMR)
- `sail artisan test [--filter=X]`, `sail bin pint --dirty`
- `sail shell` → `yt-dlp …` available in the dev container. Queue worker (`queue:listen`) and scheduler (`schedule:work`) run automatically via supervisord in the dev container (`docker/dev/supervisord.conf`).
- After editing `docker/dev/*`: `sail build --no-cache && sail up -d`.

## Conventions
- Code, identifiers, comments, commits: English. **UI text: French**, always via `__()` with keys in `lang/fr/*.php` (no hardcoded UI strings).
- PHP: strict types, typed properties/returns, constructor injection, `final` classes by default, small single-purpose classes. Follow Laravel conventions; Pint default preset.
- Config only via `config/ytd.php` (reads `YTD_*` env). Never call `env()` outside `config/`.
- JS: vanilla ES modules in `resources/js/`, bundled by Vite. **No inline `<script>`, no `on*=` attributes, no JS in Blade.** Views expose data via `data-*` attributes; JS binds on `DOMContentLoaded` by selector.
- CSS: Tailwind utility classes. Colors only through theme tokens (`bg-primary`, `text-muted`…) defined in `resources/css/app.css` `@theme` — never raw palette colors (`bg-blue-500`) or hex in views.
- Never shell out with string concatenation: use `Symfony\Component\Process\Process` with an argv array. Always pass `--` before user URLs to yt-dlp.
- All yt-dlp access goes through `App\Services\YtDlp\YtDlp` (mockable in tests; tests never call the real binary or network).
- Tests: PHPUnit feature tests per endpoint, unit tests for pure logic (format selector, cache key, eviction).
