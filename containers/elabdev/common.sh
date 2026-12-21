# shellcheck shell=bash
# Shared by the elabdev scripts: source it from the repository root.

# The container runs with the UID/GID of the user running the scripts, and the image refuses to run as root.
if [ "$(id -u)" = "0" ]; then
    echo "error: don't run the elabdev scripts as root: use a user in the docker group (see \"From a root shell\" in AGENTS.md)" >&2
    exit 1
fi
WORKER_UID=$(id -u)
WORKER_GID=$(id -g)
export WORKER_UID WORKER_GID

ELABDEV_DATA="${HOME:?HOME must be set}/.local/share/elabdev"
ELABDEV_CACHE="${HOME}/.cache/elabdev"
# CA(s) of a TLS-inspecting proxy, trusted for the downloads only
EXTRA_CA_CERT=${EXTRA_CA_CERT:-$HOME/proxy-ca.pem}

elabdev_compose() {
    docker compose -f containers/elabdev/docker-compose.yml "$@"
}

elabdev_make_dirs() {
    mkdir -pv "$ELABDEV_DATA"/{exports,uploads,mysql,certs} "$ELABDEV_CACHE"
}

# mkcert gives a certificate trusted by the local browsers. Without it, fall back to a self-signed one:
# enough for the app to start, curl -k and the tests.
elabdev_make_certs() {
    local certs="$ELABDEV_DATA/certs"
    if [ -f "$certs/elab.localhost.pem" ]; then
        return
    fi
    if command -v mkcert >/dev/null; then
        mkcert -install
        (cd "$certs" && mkcert elab.localhost)
        return
    fi
    echo "mkcert not found: creating a self-signed certificate for elab.localhost"
    openssl req -x509 -newkey rsa:2048 -nodes -days 365 -subj "/CN=elab.localhost" \
        -addext "subjectAltName=DNS:elab.localhost" \
        -keyout "$certs/elab.localhost-key.pem" -out "$certs/elab.localhost.pem" 2>/dev/null
    chmod 644 "$certs"/elab.localhost*.pem
}

# Build the dev image. With ELABIMG_BASE (e.g. elabftw/elabimg:edge), build it on that published image
# instead of building elabimg from source, which is only needed when changing containers/elabimg/.
elabdev_build() {
    if [ -z "${ELABIMG_BASE:-}" ]; then
        elabdev_compose build
        return
    fi
    local args=(--build-arg "ELABIMG_BASE=$ELABIMG_BASE")
    if [ -n "${HTTPS_PROXY:-}" ]; then
        args+=(--network host --build-arg HTTPS_PROXY --build-arg NO_PROXY)
    fi
    if [ -f "$EXTRA_CA_CERT" ]; then
        args+=(--secret "id=extra_ca,src=$EXTRA_CA_CERT")
    fi
    docker build "${args[@]}" -f containers/elabdev/Dockerfile -t elabftw/elabdev:edge .
}

# Run a command that downloads something, in the dev container. Behind a proxy (HTTPS_PROXY), the container
# usually can't reach it (it listens on the host's loopback): use a throwaway one on the host network instead,
# with the same mounts, so the caches (and corepack's yarn) are shared with the running container.
elabdev_exec_net() {
    local args=()
    # the GitHub token is only for composer: don't expose it to yarn and the install scripts of packages
    if [ "$1" = "composer" ]; then
        args+=(-e COMPOSER_AUTH)
    fi
    if [ -z "${HTTPS_PROXY:-}" ]; then
        docker exec ${args[@]+"${args[@]}"} elabftw "$@"
        return
    fi
    args+=(-e HTTPS_PROXY -e NO_PROXY
        # yarn 4 and node's fetch (used by corepack) ignore HTTPS_PROXY without these
        -e "YARN_HTTPS_PROXY=$HTTPS_PROXY" -e NODE_USE_ENV_PROXY=1
        # corepack gets yarn from the npm registry rather than repo.yarnpkg.com: one host less to allow
        -e COREPACK_NPM_REGISTRY=https://registry.npmjs.org)
    if [ -f "$EXTRA_CA_CERT" ]; then
        # the image's CAs plus the proxy's, for php/composer, git and node
        {
            docker run --rm --entrypoint cat elabftw/elabdev:edge /etc/ssl/certs/ca-certificates.crt
            cat "$EXTRA_CA_CERT"
        } > "$ELABDEV_CACHE/ca-bundle.pem"
        args+=(-e SSL_CERT_FILE=/var/cache/elabftw/ca-bundle.pem -e GIT_SSL_CAINFO=/var/cache/elabftw/ca-bundle.pem
            -e NODE_EXTRA_CA_CERTS=/var/cache/elabftw/ca-bundle.pem)
    fi
    docker run --rm --network host --user "$WORKER_UID:$WORKER_GID" --entrypoint "" "${args[@]}" \
        -v "$PWD:/elabftw" -v "$ELABDEV_CACHE:/var/cache/elabftw" -w /elabftw elabftw/elabdev:edge "$@"
}
