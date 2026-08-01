# Squash Court Stats — agent guide

Canonical agent instruction file for this repository. `CLAUDE.md` and
`GEMINI.md` are symlinks to it, so every tool reads identical content. Edit this
file only.

## What this is

A Laravel 12 dashboard application presenting global squash venue and court
statistics, replacing a former Zoho Analytics setup. It also ships a WordPress
plugin so site owners can embed the dashboards and reports via iframe.

- **Production:** `https://stats.squashplayers.app`
- **Local:** `https://spa.test` (Laravel Herd, linked as `spa`)
- **Repository:** GitHub `itomic/squash-court-stats`

## Where the knowledge is

- `memory-bank/` — the maintained project memory. Read `projectbrief.md` first,
  then `activeContext.md` and `progress.md` for current state.
- `docs/architecture/`, `docs/features/`, `docs/deployment/` — detailed design
  and operational documentation.
- `../AGENTS.md` — the ecosystem-wide guide covering how this app relates to the
  Flutter app, the backend, and Courts Near Me.

## Database

Reads a **shared** MariaDB database on `atlas.itomic.com` (`squahliv_db`, user
`squahliv_cursor`), configured via `SQUASH_DB_*` variables in `.env`. Other apps
in this ecosystem read the same database, so treat schema changes as
cross-cutting rather than local to this repo.

## Branches and deployment

- `develop` — development work
- `main` — **production; pushing here triggers automatic cPanel deployment**

Deployment runs on `atlas.itomic.com` under the `stats` cPanel user, driven by a
GitHub webhook plus `deploy.sh` / `deploy-cron.sh`. Note that the `/home/stats/*`
paths inside those scripts are *server* paths and are unrelated to where this
repo sits locally.

## Working conventions

Documentation is plain Markdown so that Cursor, Claude Code and Codex all read
the same material. Anything Cursor-specific under `.cursor/` is a pointer or a
performance setting, never a place to store knowledge. Use relative links in
documentation — absolute paths break for other tools and machines.
