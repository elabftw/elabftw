# eLabFTW — notes for agents

This file holds the rules that apply to every change. Deeper reference material lives in
[`.agents/`](.agents/README.md): start there to find where things are and how they fit together.

| Need | Read |
|---|---|
| How a request flows from nginx to a model | [`.agents/architecture.md`](.agents/architecture.md) |
| Where PHP code lives, model hierarchy, permissions | [`.agents/backend.md`](.agents/backend.md) |
| REST API v2 routing and the OpenAPI spec | [`.agents/api.md`](.agents/api.md) |
| TypeScript, webpack, Twig templates, SCSS | [`.agents/frontend.md`](.agents/frontend.md) |
| Translations (gettext, i18next) | [`.agents/i18n.md`](.agents/i18n.md) |
| Tables, migrations, SQL helpers | [`.agents/database.md`](.agents/database.md) |
| Docker images, background services, CI, env vars | [`.agents/infrastructure.md`](.agents/infrastructure.md) |
| Running and writing tests | [`.agents/testing.md`](.agents/testing.md) |
| Step-by-step recipes for recurring tasks | [`.agents/skills/`](.agents/skills/) |

## Dev environment

The app runs in the `elabftw/elabdev` image (the dev variant of the production `elabftw/elabimg`),
with `DEV_MODE=true`. The repo is bind-mounted into the container at `/elabftw`.

**All PHP, Composer, Node/Yarn and `bin/console` commands run INSIDE the container, never on the host.**

- Check it's up: `docker ps` → containers `elabftw` (app) and `mysql` (DB)
- Start the stack: `./containers/elabdev/start.sh` (compose file: `containers/elabdev/docker-compose.yml`)
- Fresh machine: `ELABIMG_BASE=elabftw/elabimg:edge ./containers/elabdev/init.sh`. `ELABIMG_BASE` builds the dev
  image on the published `elabimg` instead of building it from source, which is only needed when changing
  `containers/elabimg/`. It also works without `mkcert` and behind a proxy (`HTTPS_PROXY`, with the CA of a
  TLS-inspecting one in `~/proxy-ca.pem`)
- Run a command: `docker exec elabftw <cmd>` — never use `-it`, there is no TTY
- Web UI: https://elab.localhost:3148 (self-signed cert, use `curl -k`)
- phpMyAdmin: http://localhost:8082 (user `elabftw`, password in the `mysql` service of the compose file)
- Logs: `docker logs elabftw`

If the container isn't running, start it before doing anything else. Don't work around a missing
container by installing tools on the host. The hosts the setup needs, in case your network is restricted,
are listed in [`.agents/infrastructure.md`](.agents/infrastructure.md#restricted-networks).

### From a root shell

As on a developer machine, the scripts and the container run as a regular user in the `docker` group: the image
refuses to run as root. In a root shell (cloud sandboxes, CI), create one, once:

```bash
useradd --create-home --groups docker elabdev
# behind a TLS-inspecting proxy only: its CA(s), for git and for the downloads of the setup
install -m 644 /path/to/proxy-ca.pem /home/elabdev/proxy-ca.pem
git config --global http.sslCAInfo /home/elabdev/proxy-ca.pem
git clone https://github.com/elabftw/elabftw.git /home/elabdev/elabftw
git config --global --add safe.directory /home/elabdev/elabftw
chown -R elabdev: /home/elabdev
```

Then work in `/home/elabdev/elabftw` and run commands as `elabdev` with `runuser -u elabdev --` (it keeps
`HTTPS_PROXY`), starting with the setup:

```bash
runuser -u elabdev -- env ELABIMG_BASE=elabftw/elabimg:edge ./containers/elabdev/init.sh
runuser -u elabdev -- docker exec elabftw <cmd>
```

Files you edit or commit as root become owned by root, and the container can't write them: run
`chown -R elabdev: /home/elabdev/elabftw` after changing files, before running commands.

## Common tasks

| Task | Command |
|---|---|
| PHP deps | `docker exec elabftw composer install` |
| JS deps | `docker exec elabftw yarn install` |
| Build JS + main CSS | `docker exec elabftw yarn buildall:dev` |
| Build PDF-export CSS only | `docker exec elabftw yarn buildcss` |
| One PHP test file (against the dev DB) | `docker exec elabftw php vendor/bin/phpunit tests/unit/<path>Test.php` |
| All PHP tests (against the dev DB) | `docker exec elabftw yarn unit-ci` (= `php vendor/bin/phpunit`; repopulate first, see [`.agents/testing.md`](.agents/testing.md)) |
| Isolated / full test suite | `./tests/run.sh unit` / `./tests/run.sh` on the host: it starts its own containers and needs a TTY (slow) |
| Lint/static analysis before commit | `docker exec elabftw yarn pre-commit` |
| Everything CI checks | `yarn full` — must pass before a PR. Its lint and static-analysis steps run in the container; its last step (`yarn test unit`) calls `tests/run.sh`, which needs Docker on the host (see [`.agents/testing.md`](.agents/testing.md)) |
| Static analysis | `docker exec elabftw yarn phpstan` / `yarn psalm` |
| PHP code style | `docker exec elabftw yarn phpcs` |
| Regenerate JS i18n terms | `docker exec elabftw bin/console dev:i18n4js` |

Other scripts are in the `scripts` section of `package.json`; check there before inventing a command.

Watchers (`yarn watchjs`, `yarn watchpdfcss`) never exit: only run them in the background, and prefer
a one-shot `yarn buildall:dev` when you just need to verify a change.

`main.scss` is bundled by webpack with the JS, so SCSS changes need `buildall:dev` (or `watchjs`),
not `buildcss`. Rebuild before checking anything in the browser.

## Database changes

Migrations live in `src/sql/`. Do NOT add new numbered `schemaNNN.sql` files and do NOT bump
`SchemaVersionChecker::REQUIRED_SCHEMA`.

1. `docker exec elabftw bin/console dev:genschema <short_name>` → creates
   `migration-<uuid>_<name>.sql` and `migration-<uuid>_<name>.down.sql` (templates only)
2. Write both the up and the down SQL. The up migration must be safe with `db:update --force`.
3. Update `src/sql/structure.sql` so fresh installs get the final structure
   (and `src/Models/Config.php` if config defaults change).
4. Test it: `bin/console db:update`, `db:status`, `db:revert <uuid>`, then `db:update` again.
5. Run `composer dump-autoload` after adding/removing migration files.
6. If SQL alone cannot move the data (e.g. compression), add a PHP data step: implement
   `DataMigrationInterface` and map it in `Migrations::getDataStep()`. It runs before the up file and
   after the down file, and must be safe to re-run. See `Services/LegacyRevisionsMigration.php`.

Never use `dev:forceschema` unless explicitly asked; it changes migration state without touching the DB.

## Code organization

- `web/` — real entry pages (experiments.php, database.php, login.php…)
- `src/Models` — CRUD classes; `src/Services`, `src/Elabftw` — services/utilities
- `src/ts` — all frontend code (TypeScript, bundled by webpack)
- `src/scss`, `src/sql`, `src/langs`, `src/tools`
- `containers/` — Docker images; `documentation/` — docs site; `apidoc/` — API specs
- PSR-4 autoloading: namespace `Elabftw\` maps to `src/` (e.g. `Elabftw\Models\Items` is `src/Models/Items.php`)

A full directory map is in [`.agents/backend.md`](.agents/backend.md).

Glossary: Experiments, Resources, and their templates are all **Entities**. In code, Resources are
**Items** and Resource templates are **ItemsTypes**.

## Conventions

- PHP follows PSR standards; respect `.editorconfig` (no trailing whitespace, no BOM).
- camelCase in PHP and JS; dash-separated names for CSS classes in HTML.
- Frontend: vanilla TypeScript only. No jQuery selectors or functions.
- Comments explain *why*, not *what*.
- Exceptions:
  - Never throw a generic `Exception`; use one from `Elabftw\Exceptions`.
  - `ImproperActionException` for bad requests, `ForbiddenException` for authorization.
  - Throw as soon as something goes wrong instead of returning `bool`.
  - Don't catch exceptions in models, only in controllers.
- Request parameters: validate required values in `$params` / `$reqBody` with `Elabftw\Params\Guard`
  (e.g. `Guard::getNonEmptyStringValueOfRequiredParam()`, `getNonZeroPositiveIntValueOfRequiredParam()`,
  `ensureRequiredKeysPresent()`) instead of hand-written `isset`/`empty` checks or `?? ''` fallbacks
  that let a missing value through. Read the value from the Guard call where it is used. If a check you
  need is missing, add a method to `Guard` rather than validating inline.

## Tests

- Get users and entities from `Elabftw\Traits\TestsUtilsTrait` (`src/Traits/TestsUtilsTrait.php`) instead of
  building them inline in a test: e.g. `getRegularUserInTeam()`, `getFreshAdminInTeam()`,
  `getFreshEntityWithGivenUser()`, and the `entityTypes()` / `concreteEntityTypes()` data providers.
- If a test needs a kind of user or entity the trait doesn't provide yet, add a helper to the trait
  rather than a private method in the test class, so other tests can reuse it.
- Helpers that write to the database (promoting a user, changing a membership) must run inside a
  transaction that the test rolls back in `tearDown()`.

## Git

- Branch from `master`; PRs target `master`.
- Run `yarn pre-commit` (inside the container) before committing.
- All PR code must be reviewed by a human and tested. Don't open PRs autonomously; leave that to the maintainer.
