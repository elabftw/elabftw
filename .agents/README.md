# Agent documentation

Reference material for coding agents (and humans) working on eLabFTW. The rules that apply to every
change are in [`AGENTS.md`](../AGENTS.md) at the repository root: read that first.

These files describe how the application is put together so you can go straight to the right file
instead of searching. They are a map, not a copy of the code: when a detail here disagrees with the
code, the code wins, and the doc should be fixed in the same change.

| File | Covers |
|---|---|
| [architecture.md](architecture.md) | Request lifecycle: nginx → `web/*.php` / API → `init.inc.php` → controller → model → Twig/JSON |
| [backend.md](backend.md) | `src/` directory map, entity model hierarchy, `RestInterface`, permissions, users, Db access |
| [api.md](api.md) | REST API v2: routing, endpoints and submodels, auth by key or session, OpenAPI spec |
| [frontend.md](frontend.md) | TypeScript layout, webpack entries, `data-action` handlers, `Api` client, Twig, SCSS |
| [i18n.md](i18n.md) | gettext in PHP/Twig, i18next in TypeScript, generated files |
| [database.md](database.md) | Main tables, naming patterns, migrations, SQL helper procedures |
| [infrastructure.md](infrastructure.md) | Docker images, s6 services (nginx, php-fpm, chronos, invoker), storage, env vars, CI |
| [testing.md](testing.md) | PHPUnit and Cypress suites, test containers, how to run one test |

## Skills

[`skills/`](skills/) holds step-by-step recipes for tasks that come up often and touch several files.
Each skill is a folder with a `SKILL.md` whose front matter says when to use it.

| Skill | Use it to |
|---|---|
| [add-api-endpoint](skills/add-api-endpoint/SKILL.md) | Expose a new model (or submodel) through `/api/v2/` |
| [database-migration](skills/database-migration/SKILL.md) | Change the database schema |
| [add-translatable-string](skills/add-translatable-string/SKILL.md) | Add user-facing text in PHP, Twig or TypeScript |
| [add-frontend-action](skills/add-frontend-action/SKILL.md) | Make a button or link do something in the browser |

## Keeping this up to date

If a change moves a file, renames a concept or adds a new kind of thing (a new top-level folder, a new
background service, a new way to register something), update the matching file here in the same change.
