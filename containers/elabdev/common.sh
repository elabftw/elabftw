# shellcheck shell=bash
# Shared by the elabdev scripts: source it from the repository root.

# The image refuses to run as root, so a root shell (CI, sandboxes, cloud agents) runs the container as 1000.
# The folders bind-mounted into the container must then belong to that user: see elabdev_fix_ownership.
WORKER_UID=${WORKER_UID:-$(id -u)}
WORKER_GID=${WORKER_GID:-$(id -g)}
if [ "$WORKER_UID" = "0" ]; then
    WORKER_UID=1000
    WORKER_GID=1000
fi
export WORKER_UID WORKER_GID

ELABDEV_DATA="${HOME:?HOME must be set}/.local/share/elabdev"
ELABDEV_CACHE="${HOME}/.cache/elabdev"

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

# Only needed when this shell runs as root but the container doesn't (see above)
elabdev_fix_ownership() {
    if [ "$(id -u)" != "0" ] || [ "$WORKER_UID" = "0" ]; then
        return
    fi
    chown -R "$WORKER_UID:$WORKER_GID" . "$ELABDEV_CACHE" "$ELABDEV_DATA"/{exports,uploads,certs}
    # git refuses to work in a repository owned by another user
    git config --global --get-all safe.directory | grep -qxF "$PWD" || git config --global --add safe.directory "$PWD"
}
