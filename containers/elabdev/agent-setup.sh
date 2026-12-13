#!/usr/bin/env bash
# Get a working dev instance with as little as possible: for coding agents, CI and restricted environments.
# Execute this from project's root. It is safe to run again: finished steps are skipped or quick, and a database
# that already has tables is kept.
#
# Compared to init.sh:
# - the dev image is built on top of the published elabftw/elabimg:edge instead of building elabimg from source
# - only the elabftw and mysql containers are started (start.sh --minimal)
# - it works without mkcert (self-signed certificate instead)
# - behind an HTTP(S) proxy (HTTPS_PROXY), the steps that download something run with the host network,
#   as containers often cannot reach a proxy listening on the host's loopback
#
# Environment:
#   EXTRA_CA_CERT  path to a PEM file with the CA(s) of a TLS-inspecting proxy, trusted for the downloads only
#                  (default: ~/proxy-ca.pem if it exists, where AGENTS.md puts it for the elabdev user)
#   SKIP_POPULATE  set to 1 to never populate the database (by default, only an empty one is populated)
#   RESET_DB       set to 1 to wipe the database and fill it again with test data, even if it has tables
#   COMPOSER_AUTH  passed on to composer install (e.g. a GitHub token, if api.github.com refuses anonymous calls)
#   SKIP_ASSETS    set to 1 to skip yarn buildall:dev (the JS/CSS bundle, needed for the UI and some tests)
set -eu
source containers/elabdev/common.sh

image=elabftw/elabdev:edge
if [ -z "${EXTRA_CA_CERT:-}" ] && [ -f ~/proxy-ca.pem ]; then
    EXTRA_CA_CERT=~/proxy-ca.pem
fi

# Arguments to pass the proxy and the CA to docker build and docker run
proxy_args=()
if [ -n "${HTTPS_PROXY:-${https_proxy:-}}" ]; then
    proxy=${HTTPS_PROXY:-${https_proxy:-}}
    noproxy=${NO_PROXY:-${no_proxy:-}}
    proxy_args+=(--network host)
    for var in HTTPS_PROXY https_proxy HTTP_PROXY http_proxy; do
        proxy_args+=(--build-arg "$var=$proxy")
    done
    proxy_args+=(--build-arg "NO_PROXY=$noproxy" --build-arg "no_proxy=$noproxy")
fi

echo "▶ Dev image"
if docker image inspect "$image" >/dev/null 2>&1; then
    echo "$image already exists, not rebuilding it (docker rmi $image to force it)"
else
    secret_args=()
    if [ -n "${EXTRA_CA_CERT:-}" ]; then
        secret_args+=(--secret "id=extra_ca,src=$EXTRA_CA_CERT")
    fi
    docker build ${proxy_args[@]+"${proxy_args[@]}"} ${secret_args[@]+"${secret_args[@]}"} \
        --build-arg ELABIMG_BASE=elabftw/elabimg:edge \
        -f containers/elabdev/Dockerfile -t "$image" .
fi

echo "▶ Folders and certificate"
elabdev_make_dirs
elabdev_make_certs

echo "▶ Containers"
./containers/elabdev/start.sh --minimal

# Run a command that downloads something. Without a proxy, in the running container, as init.sh does.
# With one, in a throwaway container on the host network with the same mounts, so its downloads go through
# the proxy, and corepack, composer and yarn fill the same cache as the running container uses.
with_network() {
    # -e with only a name passes the variable on without writing its value on the command line
    local auth_args=()
    if [ -n "${COMPOSER_AUTH:-}" ]; then
        auth_args=(-e COMPOSER_AUTH)
    fi
    if [ ${#proxy_args[@]} -eq 0 ]; then
        docker exec ${auth_args[@]+"${auth_args[@]}"} elabftw "$@"
        return
    fi
    local env_args=(-e "HTTPS_PROXY=$proxy" -e "https_proxy=$proxy" -e "HTTP_PROXY=$proxy" -e "http_proxy=$proxy"
        -e "NO_PROXY=$noproxy" -e "no_proxy=$noproxy"
        # yarn 4 ignores the variables above: it only uses its httpProxy/httpsProxy settings (and has no NO_PROXY)
        -e "YARN_HTTP_PROXY=$proxy" -e "YARN_HTTPS_PROXY=$proxy"
        # node's fetch (used by corepack) ignores the proxy variables without this
        -e NODE_USE_ENV_PROXY=1
        # fetch yarn from the npm registry (@yarnpkg/cli-dist) rather than repo.yarnpkg.com: one host less to allow
        -e COREPACK_NPM_REGISTRY=https://registry.npmjs.org)
    local ca_args=()
    if [ -n "${EXTRA_CA_CERT:-}" ]; then
        # the bundle of the image plus the extra CA, for openssl (php, composer) and node (corepack, yarn)
        docker run --rm --entrypoint cat "$image" /etc/ssl/certs/ca-certificates.crt > "$ELABDEV_CACHE/ca-bundle.pem"
        cat "$EXTRA_CA_CERT" >> "$ELABDEV_CACHE/ca-bundle.pem"
        # git (composer-cache-from-git.sh) uses libcurl, which ignores SSL_CERT_FILE
        ca_args=(-e SSL_CERT_FILE=/var/cache/elabftw/ca-bundle.pem -e NODE_EXTRA_CA_CERTS=/var/cache/elabftw/ca-bundle.pem
            -e GIT_SSL_CAINFO=/var/cache/elabftw/ca-bundle.pem)
    fi
    docker run --rm --network host --user "$WORKER_UID:$WORKER_GID" --entrypoint "" \
        ${env_args[@]+"${env_args[@]}"} ${ca_args[@]+"${ca_args[@]}"} ${auth_args[@]+"${auth_args[@]}"} \
        -v "$PWD:/elabftw" -v "$ELABDEV_CACHE:/var/cache/elabftw" -w /elabftw \
        "$image" "$@"
}

echo "▶ PHP and JS dependencies"
# Composer downloads GitHub packages as zipballs from api.github.com. Where that is refused (no token, or a
# sandbox that only allows git reads of github.com), fill its cache from git and install from there.
if ! with_network composer install --no-interaction; then
    echo "composer install failed: filling the Composer cache with git (github.com), then retrying"
    with_network containers/elabdev/composer-cache-from-git.sh
    with_network composer install --no-interaction
fi
with_network yarn install
# no download from here: corepack keeps yarn in the shared cache, so yarn now works in the running container too
if [ "${SKIP_ASSETS:-0}" != "1" ]; then
    docker exec elabftw yarn buildall:dev
fi

# Populating wipes the database: only do it on a fresh one, unless asked to with RESET_DB=1
db_tables() {
    # shellcheck disable=SC2016 # expanded in the mysql container
    docker exec mysql sh -c 'mysql -N -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" 2>/dev/null \
        -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"'
}
if [ "${SKIP_POPULATE:-0}" != "1" ]; then
    if [ "${RESET_DB:-0}" = "1" ] || [ "$(db_tables)" = "0" ]; then
        echo "▶ Database (wiped and filled with test data)"
        docker exec elabftw bin/init db:populate -y src/tools/populate-config.yml.dist
    else
        echo "▶ Database already initialized: kept (RESET_DB=1 to wipe it and fill it with test data again)"
    fi
fi

echo "−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−"
echo "elabftw dev instance running at: https://elab.localhost:3148"
echo "login with toto@yopmail.com and password: totototototo"
echo "run commands with: docker exec elabftw <cmd>"
echo "−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−"
