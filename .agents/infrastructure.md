# Infrastructure

eLabFTW ships as a single Docker image. Its Dockerfile and service config live in this repository
under `containers/`, so a change to nginx, PHP settings or background jobs is a normal code change.

## Images (`containers/`)

| Folder | Image | Purpose |
|---|---|---|
| `elabimg/` | `elabftw/elabimg` | Production image: Alpine + nginx (custom build) + PHP-FPM + Go helpers, managed by s6-overlay |
| `elabdev/` | `elabftw/elabdev` | Dev image: `elabimg` + Node/corepack (Yarn), Composer and PHP tooling. Repo bind-mounted at `/elabftw`. Not published: built locally, on the published `elabftw/elabimg:edge` (`agent-setup.sh`, quick) or on a local `elabimg` build (`init.sh`) |
| `elabtmp/` | `elabftw/elabtmp` | Throwaway instance used by `tests/run.sh` |
| `mysqltmp/` | – | MySQL for `elabtmp` |
| `circleci/` | `elabftw/circleci` | Image used in CircleCI jobs |
| `cypress/` | – | Cypress runner for end-to-end tests |
| `elabctl/` | – | `elabctl.sh`, the admin's management script for production installs (backup, update, …) |

Building the production image from the repo root:
`docker build -t elabftw/elabimg:X.Y.Z --build-arg ELABFTW_VERSION=X.Y.Z -f containers/elabimg/Dockerfile .`
(it is a multi-stage build: Go helpers, nginx, OpenBabel, ImageMagick, s6, then the app).

## Services inside `elabimg`

| Service | Config | Role |
|---|---|---|
| nginx | `elabimg/nginx/` (`nginx.conf`, `common.conf`, `https.conf`/`http.conf`, `cors.conf`) | TLS, static files, routing, API rate limiting, `/healthcheck`, maintenance mode |
| php-fpm | `elabimg/php/` (`php.ini`, `php-fpm.conf`, `elabpool.conf`) | Runs `web/*.php`; pool env vars are injected from the container env |
| chronos | `elabimg/helpers/chronos.go` | Scheduler: `notifications:send`, `webhooks:send` (every minute), `notifications:tsbalance`, `idps:refresh` (daily), `notifications:send-expiration` (weekly) |
| invoker | `elabimg/helpers/invoker.go` | Listens on `/run/elabftw/invoker.sock` and runs `bin/console` commands asynchronously (exports). PHP side: `src/Elabftw/Invoker.php` |
| entrypoint | `elabimg/entrypoint/docker-entrypoint.sh` | Runs at start: renders config templates from env vars, sets the nginx PHP allowlist, prepares `/run` |

To add a scheduled job, add a line to the jobs list in `chronos.go` (and a test in `chronos_test.go`).
Go helpers are tested with `go test -race -v chronos.go chronos_test.go` (see `elabimg/helpers/README.md`).

## Paths inside the container

| Path | Content |
|---|---|
| `/elabftw` | Application code (bind mount of the repo in dev) |
| `/var/lib/elabftw/uploads` | Uploaded files (`Storage\Local`) |
| `/var/lib/elabftw/exports` | Generated exports (`Storage\Exports`, or S3 if `s3_exports_toggle`) |
| `/var/cache/elabftw/` | PHP/Twig cache, nginx cache, Composer and corepack caches (dev) |
| `/etc/elabftw/certs` | TLS certificates |
| `/run/elabftw/` | Invoker socket and runtime files (tmpfs) |

Storage backends are selected through `Enums\Storage` (`LOCAL`, `S3`, `MEMORY`, `CACHE`, `FIXTURES`,
`EXPORTS`); S3 settings come from the `config` table plus `ELAB_AWS_ACCESS_KEY`/`ELAB_AWS_SECRET_KEY`.

## Environment variables

Read in PHP only through `Elabftw\Elabftw\Env` (`asString`, `asInt`, `asBool`, `asUrl`). Commonly used:

| Variable | Use |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `DB_CERT_PATH` | MySQL connection |
| `SECRET_KEY` | Encryption key for secrets stored in DB (generate with `bin/init tools:genkey`) |
| `SITE_URL` | Public URL; used in API `Location` headers, emails, links |
| `DEV_MODE` | Dev behaviour: Twig not cached, migrations discovered from disk, dev toolbar |
| `DEMO_MODE` | Restrictions for the public demo |
| `MAX_UPLOAD_SIZE`, `MAX_UPLOAD_TIME` | Upload limits |
| `INVOKER_PSK` | Shared key between PHP and the invoker |
| `DB_QUERY_PROFILING`, `DB_QUERY_LOG_MIN_MS` | Log slow SQL queries |
| `ALLOW_ORIGIN`, `ALLOW_METHODS`, `ALLOW_HEADERS` | CORS for the API |
| `USE_OPENCLONING`, `OPENCLONING_URL` | OpenCloning (molecular biology) integration, served at `/syc.php` |

The full, documented list for administrators is in `documentation/docs/` and the example compose file
`containers/elabimg/docker-compose.yml-EXAMPLE`.

## Dev stack (`containers/elabdev/docker-compose.yml`)

| Container | Port | Notes |
|---|---|---|
| `elabftw` (service `web`) | https://elab.localhost:3148 | App, `DEV_MODE=true`; extra env from optional `containers/elabdev/env.local` |
| `mysql` | – | MySQL 8.4; credentials in the compose file |
| `phpmyadmin` | http://localhost:8082 | DB browser |
| `swagger` | http://localhost:8085 | Swagger UI for `apidoc/v2` |
| `opencloning` | – | OpenCloning backend |

Commented-out services: Redis, LDAP + phpLDAPadmin (for LDAP auth testing), Keeex.
Helper scripts (run from the repo root; shared bits in `common.sh`):

| Script | Does |
|---|---|
| `agent-setup.sh` | Everything for a working instance with the least downloads: dev image on `elabftw/elabimg:edge`, minimal stack, dependencies, assets, DB populated if empty (`RESET_DB=1` to wipe and refill it). For agents, CI and restricted networks; safe to re-run |
| `init.sh` | First setup on a developer machine: builds `elabimg` from source (needed when changing `containers/elabimg/`), starts every service |
| `start.sh [--minimal]` / `stop.sh` | Start / stop the stack. `--minimal` starts only `elabftw` and `mysql`, with `USE_OPENCLONING=false` |
| `rebuild-and-watch.sh` | Rebuild, start, then `yarn watchjs` |
| `clean.sh` | Remove the containers, images and data |
| `composer-cache-from-git.sh` | Fill Composer's cache from git when GitHub zipballs can't be downloaded (run in the container; `agent-setup.sh` uses it) |

Data lives under `~/.local/share/elabdev/` and `~/.cache/elabdev/` on the host; the cache holds the corepack,
Composer and Yarn caches, so once `yarn` has run once, it also works in a container without network access.

The container runs with the UID/GID of the user running the scripts, and the image refuses to run as root, so
the scripts refuse a root shell: there, create an `elabdev` user, clone into `/home/elabdev/elabftw` and run the
scripts as `elabdev` (steps in AGENTS.md, "From a root shell"). `agent-setup.sh` takes the proxy CA from
`~/proxy-ca.pem` when `EXTRA_CA_CERT` isn't set. Without `mkcert`, the
certificate for `elab.localhost` is self-signed. Variables of the `web` service can't be overridden from
`env.local` when they are set in the compose file's `environment:`, unless written as `${VAR:-default}`
there, like `USE_OPENCLONING`.

## Restricted networks

Hosts the dev setup downloads from, for an allowlist (at the time of writing):

| Step | Hosts |
|---|---|
| Images (`elabftw/elabimg:edge`, `mysql:8.4`, `composer`) | `registry-1.docker.io`, `auth.docker.io`, `production.cloudflare.docker.com` |
| `elabdev` Dockerfile (apk, corepack) | `dl-cdn.alpinelinux.org`, `registry.npmjs.org` |
| `composer install` | `repo.packagist.org`, `api.github.com`, `codeload.github.com`; or, through the fallback of `agent-setup.sh`, `github.com` (git) instead of the last two |
| `yarn install` | `registry.npmjs.org`, `registry.yarnpkg.com`; corepack fetches Yarn itself from `repo.yarnpkg.com`, or from `registry.npmjs.org` with `COREPACK_NPM_REGISTRY=https://registry.npmjs.org` (what `agent-setup.sh` sets behind a proxy) |
| Building `elabimg` from source (only for `init.sh`) | also `nginx.org`, `pecl.php.net`, `github.com`, `objects.githubusercontent.com`, `release-assets.githubusercontent.com` |
| Optional services of `start.sh` without `--minimal` | `manulera/opencloning`, `phpmyadmin/phpmyadmin`, `swaggerapi/swagger-ui` images |

Composer downloads packages as GitHub zipballs through `api.github.com`; if anonymous calls are refused there,
give it a token (`COMPOSER_AUTH`, which `agent-setup.sh` passes on to `composer install`). Where neither `api.github.com` nor `codeload.github.com` can be reached but git
reads of `github.com` work (some agent sandboxes), `agent-setup.sh` falls back to `composer-cache-from-git.sh`:
it fetches each locked commit with a shallow `git fetch` and puts a zip of it in Composer's cache, so
`composer install` then needs no download. This also covers dist-only packages such as `phpstan/phpstan`, which
`--prefer-source` can't install.

Behind a proxy (`HTTPS_PROXY` set), `agent-setup.sh` builds with `--network host` and the proxy as build
arguments, and runs the downloading steps (`composer install`, `yarn install`) in a throwaway container on the
host network: containers usually cannot reach a proxy that listens on the host's loopback, so
`docker exec elabftw composer install` would fail there. It also sets `NODE_USE_ENV_PROXY=1`: without it, Node's
`fetch`, which corepack uses to download Yarn, ignores the proxy variables. Yarn 4 ignores them too, so it also sets
`YARN_HTTP_PROXY`/`YARN_HTTPS_PROXY`; Yarn has no `NO_PROXY` equivalent, so all its requests go through the proxy. For a TLS-inspecting proxy, give its CA with
`EXTRA_CA_CERT=/path/to/ca.pem` (one or more PEM certificates: give all of them if the environment intercepts with
several CAs, e.g. one for proxied and one for direct connections): the `elabdev` Dockerfile takes it as a build secret (`--secret id=extra_ca`)
and only trusts it during the build step that downloads, so it is not kept in the image.

## CI

| Where | What |
|---|---|
| CircleCI (`.circleci/config.yml`) | On every push/PR: build the test image, then in parallel `code_linters` (stylelint, eslint, php-cs-fixer, twigcs, psalm, phpstan), `php_unit_tests` (with coverage → Codecov), `cypress_e2e_tests` (Firefox + Chrome). Weekly: Cypress translation tests |
| GitHub Actions (`.github/workflows/`) | `codeql.yml`, `codespell.yml` on push/PR; image builds (`build_nightly`, `build_edge`, `build_release`); `openapi.yml` attaches the bundled spec to releases; `trigger-documentation.yml` rebuilds docs; `codeberg-mirror.yml` |

Locally, `yarn full` runs what CI checks (see [testing.md](testing.md)).

## Documentation site

`documentation/` is a Docusaurus site (user, admin and contributor docs, published at
doc.elabftw.net). `documentation/docs/contributing/devdoc.md` is the human developer guide; keep it
consistent with `AGENTS.md` when changing a workflow.
