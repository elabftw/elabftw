# Infrastructure

eLabFTW ships as a single Docker image. Its Dockerfile and service config live in this repository
under `containers/`, so a change to nginx, PHP settings or background jobs is a normal code change.

## Images (`containers/`)

| Folder | Image | Purpose |
|---|---|---|
| `elabimg/` | `elabftw/elabimg` | Production image: Alpine + nginx (custom build) + PHP-FPM + Go helpers, managed by s6-overlay |
| `elabdev/` | `elabftw/elabdev` | Dev image: `elabimg` + Node/corepack (Yarn), Composer and PHP tooling. Repo bind-mounted at `/elabftw`. Not published: built locally by `init.sh`, on a local `elabimg` build, or on the published `elabftw/elabimg:edge` with `ELABIMG_BASE=elabftw/elabimg:edge` (quicker) |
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
Helper scripts (run from the repo root, as a user in the `docker` group; shared bits in `common.sh`):
`init.sh` (first setup), `start.sh`, `stop.sh`, `rebuild-and-watch.sh`, `clean.sh`. Data lives under
`~/.local/share/elabdev/` and `~/.cache/elabdev/` on the host.

`init.sh` options, all from the environment: `ELABIMG_BASE=elabftw/elabimg:edge` to build the dev image on the
published `elabimg` rather than building it from source; `HTTPS_PROXY` (and `NO_PROXY`) to download through a
proxy; `~/proxy-ca.pem` (or `EXTRA_CA_CERT`) for the CA(s) of a TLS-inspecting one; `COMPOSER_AUTH` for a GitHub
token. Without `mkcert`, the certificate for `elab.localhost` is self-signed.

## Restricted networks

Hosts the dev setup downloads from, for an allowlist (at the time of writing):

| Step | Hosts |
|---|---|
| Images (`elabftw/elabimg:edge`, `mysql:8.4`, `composer`, `manulera/opencloning`, `phpmyadmin/phpmyadmin`, `swaggerapi/swagger-ui`) | `registry-1.docker.io`, `auth.docker.io`, `production.cloudflare.docker.com` |
| `elabdev` Dockerfile (apk, corepack) | `dl-cdn.alpinelinux.org`, `registry.npmjs.org` |
| `composer install` | `repo.packagist.org`, `api.github.com`, `codeload.github.com`; or `github.com` (git) instead of the last two, see below |
| `yarn install` | `registry.npmjs.org`, `registry.yarnpkg.com`, and `repo.yarnpkg.com` for corepack to get Yarn (not behind a proxy, see below) |
| Building `elabimg` from source (without `ELABIMG_BASE`) | also `nginx.org`, `pecl.php.net`, `github.com`, `objects.githubusercontent.com`, `release-assets.githubusercontent.com` |

Composer downloads packages as GitHub zipballs through `api.github.com`. Where that fails (anonymous calls refused:
give a token in `COMPOSER_AUTH`; or a sandbox that only allows git reads of `github.com`), `init.sh` runs
`composer-cache-from-git.sh`, which puts a zip of each locked commit, fetched with git, in Composer's cache, then
installs again.

Behind a proxy (`HTTPS_PROXY` set), containers usually can't reach it, as it listens on the host's loopback. So
`init.sh` builds the dev image with `--network host`, and runs `yarn install` and `composer install` in a
throwaway container on the host network, with the same mounts and caches (`elabdev_exec_net` in `common.sh`),
rather than with `docker exec`. There, it sets `YARN_HTTPS_PROXY` and `NODE_USE_ENV_PROXY=1` (Yarn 4 and Node's
`fetch`, used by corepack, ignore `HTTPS_PROXY`), and `COREPACK_NPM_REGISTRY=https://registry.npmjs.org` so corepack
gets Yarn from the npm registry. Yarn has no `NO_PROXY`: all its requests go through the proxy. The proxy's CA is
given to the image build as a build secret, trusted only during the downloading step and not kept in the image.
Once `yarn install` has run, corepack's copy of Yarn is in the cache, so `docker exec elabftw yarn …` works offline.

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
