# shellcheck shell=bash
# Shared by the elabdev scripts: source it from the repository root.

# The container runs with the UID/GID of the user running the scripts, and the image refuses to run as root.
# From a root shell (CI, sandboxes, cloud agents), create the elabdev user and run the scripts as elabdev:
# see "From a root shell" in AGENTS.md.
if [ "$(id -u)" = "0" ]; then
    echo "error: don't run the elabdev scripts as root: run them as the elabdev user (see \"From a root shell\" in AGENTS.md)" >&2
    exit 1
fi
WORKER_UID=$(id -u)
WORKER_GID=$(id -g)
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
