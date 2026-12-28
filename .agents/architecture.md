# Architecture: how a request is handled

eLabFTW is a classic multi-page PHP application with a REST API. There is no router framework: nginx
maps URLs to PHP files in `web/`, each of which includes the bootstrap file and hands off to a
controller.

```
browser ──► nginx ──► web/<page>.php ──► web/app/init.inc.php ──► Controller ──► Model(s) ──► Db (PDO/MySQL)
                 │                                                    │
                 │                                                    └─► App::render() → Twig template (src/templates)
                 └──► /api/v2/* ─► web/app/controllers/ApiController.php ─► Apiv2Controller ─► RestInterface model ─► JSON
```

## 1. nginx (`containers/elabimg/nginx/`)

- `common.conf` holds the routes. Only PHP files that exist in `web/` are executable: the entrypoint
  fills `%PHP_FILES_NGINX_ALLOWLIST%` with them at container start. A new `web/*.php` file therefore
  needs a container restart (or entrypoint rerun) before nginx serves it.
- `/api/v2/...` and `/api/v3/...` are rewritten to `web/app/controllers/ApiController.php` with the
  FastCGI param `ELABFTW_API_VERSION` set to `2` or `3`. `/api/v1` returns 410.
- Static assets (`web/assets/`, built by webpack) are served directly.

## 2. Entry pages (`web/`)

Each page is a thin script, for example `web/experiments.php`:

```php
require_once 'app/init.inc.php';
$Response = new ExperimentsController($App, new Experiments($App->Users, $id))->getResponse();
$Response->send();
```

| Page | Controller / role |
|---|---|
| `experiments.php`, `database.php` (Resources), `templates.php`, `resources-templates.php` | `src/Controllers/*Controller.php` extending `AbstractEntityController`; `?mode=show` (list, default), `view`, `edit`, `changelog` |
| `dashboard.php`, `inventory.php`, `compounds.php`, `*-categories.php`, `*-status.php`, `syc.php` | Controllers extending `AbstractHtmlController` (`getTemplate()` + `getData()`) |
| `admin.php`, `sysconfig.php`, `team.php`, `ucp.php`, `profile.php`, `scheduler.php`… | Older pages that render a template directly |
| `make.php` | Exports (PDF, ZIP, ELN, CSV…), via `MakeController` |
| `app/download.php` | File downloads (uploads, exports) |
| `app/controllers/*.php` | Form/POST endpoints: login, register, password reset, UCP, impersonation, heartbeat, sorting |
| `login.php`, `register.php`, `change-pass.php`, `index.php`, `metadata.php` (SAML SP metadata) | Pages that work without a session |

`EntityType::toPage()` maps an entity type to its page (`Items` → `database.php`).

## 3. Bootstrap (`web/app/init.inc.php`)

Included at the top of every page. In order it:

1. Loads Composer's autoloader, builds the Symfony `Request` and starts the `Session`.
2. Reads `Config::getConfig()` (first SQL query; fails with a help page if the DB isn't installed).
3. Validates CSRF (`Elabftw\Elabftw\Csrf`), except for the SAML ACS POST.
4. Checks the DB schema with `SchemaVersionChecker` + `Migrations` (shows the "update needed" page).
5. Builds `$App` (`src/Elabftw/App.php`): request, session, config, logger, current user, dev/demo flags.
6. Authenticates, unless the script is in `$nologinArr`:
   - `access_key` in a view URL → `AccessKeyVisitor` (anonymous read through a shared link);
   - `access_key` on `download.php` → `AnonymousUser`;
   - otherwise the "remember me" cookie → `CookieLogin` → `LoginHelper`.
7. `$App->boot()` loads the user, team, language and per-team categories/status lists.

Exceptions are mapped to responses at the bottom: `UnauthorizedException` → redirect to logout/login
(or `X-Elab-Need-Auth: 1` for XHR), `ForbiddenException` → 403 page or JSON for `/api/`, anything else → 500.

## 4. Controllers (`src/Controllers/`)

- `ControllerInterface::getResponse(): Response` is the only contract.
- HTML controllers call `$App->render($template, $vars)`, which uses Twig (`Traits/TwigTrait.php`,
  custom filters/functions in `Elabftw/TwigFilters.php` and `Elabftw/TwigFunctions.php`).
- `Apiv2Controller` dispatches API calls (see [api.md](api.md)).
- Catching exceptions happens here (or in the `web/` script), never in models.

## 5. Models (`src/Models/`)

Models do the SQL and enforce permissions. Most implement `RestInterface`
(`readOne`, `readAll`, `postAction`, `patch`, `destroy`, `getApiPath`) so the same class serves both
the HTML pages and the API. See [backend.md](backend.md).

## 6. Frontend

The rendered HTML loads `web/assets/main.bundle.js`. Almost every user action after page load is a
`fetch` to `/api/v2/` through `src/ts/Apiv2.class.ts`, followed by a partial reload of the affected
DOM elements. See [frontend.md](frontend.md).

## 7. Asynchronous and scheduled work

- **invoker**: a Go daemon listening on `/run/elabftw/invoker.sock`. PHP (`Elabftw\Elabftw\Invoker`)
  writes a message to it and it runs the matching `bin/console` command in the background. Used for
  long exports (`Make/Exports.php` → `export:process`).
- **chronos**: a Go scheduler (`containers/elabimg/helpers/chronos.go`) that runs, inside the container:
  `notifications:send` and `webhooks:send` every minute, `notifications:tsbalance` and `idps:refresh`
  daily, `notifications:send-expiration` weekly.
- Notifications and webhooks are queued in the DB (`notifications`, `webhooks_queue` tables) by the
  request and delivered by those commands.

## 8. CLI (`bin/console`, `bin/init`)

Symfony Console. Commands are in `src/Commands/`, each declared with `#[AsCommand(name: '...')]`.
`bin/init` only registers the commands usable before the app is configured (`db:install`, `db:populate`, `tools:genkey`). Groups:
`db:*` (install, update, revert, status, check, clean, populate), `dev:*` (genschema, i18n4js,
forceschema, 2fa), `cache:*`, `notifications:*`, `webhooks:send`, `export:*`, `import:*`, `prune:*`,
`uploads:*`, `idps:refresh`, `compounds:*`, `reactions:fingerprint`, `tags:teamssync`.
