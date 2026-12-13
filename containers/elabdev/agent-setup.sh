#!/usr/bin/env bash
# Get a working dev instance with as little as possible: for coding agents, CI and restricted environments.
# Execute this from project's root. It is safe to run again: finished steps are skipped or quick.
#
# Compared to init.sh:
# - the dev image is built on top of the published elabftw/elabimg:edge instead of building elabimg from source
# - only the elabftw and mysql containers are started (start.sh --minimal)
# - it works from a root shell and without mkcert
# - behind an HTTP(S) proxy (HTTPS_PROXY), the steps that download something run with the host network,
#   as containers often cannot reach a proxy listening on the host's loopback
#
# Environment:
#   EXTRA_CA_CERT  path to a PEM file with the CA of a TLS-inspecting proxy, trusted for the downloads only
#   SKIP_POPULATE  set to 1 to keep the current database (populating wipes it)
#   SKIP_ASSETS    set to 1 to skip yarn buildall:dev (the JS/CSS bundle, needed for the UI and some tests)
set -eu
source containers/elabdev/common.sh

image=elabftw/elabdev:edge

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
elabdev_fix_ownership

echo "▶ Containers"
./containers/elabdev/start.sh --minimal

# Run a command that downloads something. Without a proxy, in the running container, as init.sh does.
# With one, in a throwaway container on the host network with the same mounts, so its downloads go through
# the proxy, and corepack, composer and yarn fill the same cache as the running container uses.
with_network() {
    if [ ${#proxy_args[@]} -eq 0 ]; then
        docker exec elabftw "$@"
        return
    fi
    local env_args=(-e "HTTPS_PROXY=$proxy" -e "https_proxy=$proxy" -e "HTTP_PROXY=$proxy" -e "http_proxy=$proxy"
        -e "NO_PROXY=$noproxy" -e "no_proxy=$noproxy"
        # node's fetch (used by corepack) ignores the proxy variables without this
        -e NODE_USE_ENV_PROXY=1
        # fetch yarn from the npm registry (@yarnpkg/cli-dist) rather than repo.yarnpkg.com: one host less to allow
        -e COREPACK_NPM_REGISTRY=https://registry.npmjs.org)
    local ca_args=()
    if [ -n "${EXTRA_CA_CERT:-}" ]; then
        # the bundle of the image plus the extra CA, for openssl (php, composer) and node (corepack, yarn)
        docker run --rm --entrypoint cat "$image" /etc/ssl/certs/ca-certificates.crt > "$ELABDEV_CACHE/ca-bundle.pem"
        cat "$EXTRA_CA_CERT" >> "$ELABDEV_CACHE/ca-bundle.pem"
        ca_args=(-e SSL_CERT_FILE=/var/cache/elabftw/ca-bundle.pem -e NODE_EXTRA_CA_CERTS=/var/cache/elabftw/ca-bundle.pem)
    fi
    docker run --rm --network host --user "$WORKER_UID:$WORKER_GID" --entrypoint "" \
        ${env_args[@]+"${env_args[@]}"} ${ca_args[@]+"${ca_args[@]}"} \
        -v "$PWD:/elabftw" -v "$ELABDEV_CACHE:/var/cache/elabftw" -w /elabftw \
        "$image" "$@"
}

echo "▶ PHP and JS dependencies"
with_network composer install --no-interaction
with_network yarn install
# no download from here: corepack keeps yarn in the shared cache, so yarn now works in the running container too
if [ "${SKIP_ASSETS:-0}" != "1" ]; then
    docker exec elabftw yarn buildall:dev
fi

if [ "${SKIP_POPULATE:-0}" != "1" ]; then
    echo "▶ Database (wiped and filled with test data)"
    docker exec elabftw bin/init db:populate -y src/tools/populate-config.yml.dist
fi

echo "−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−"
echo "elabftw dev instance running at: https://elab.localhost:3148"
echo "login with toto@yopmail.com and password: totototototo"
echo "run commands with: docker exec elabftw <cmd>"
echo "−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−"
