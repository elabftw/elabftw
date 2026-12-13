#!/usr/bin/env bash
# execute this from project's root
# --minimal: only start the elabftw and mysql containers, so no other image is needed
set -eu
source containers/elabdev/common.sh

if [ "${1:-}" = "--minimal" ]; then
    if ! docker image inspect elabftw/elabdev:edge >/dev/null 2>&1; then
        echo "elabftw/elabdev:edge is missing: run containers/elabdev/agent-setup.sh (or init.sh) first" >&2
        exit 1
    fi
    # nginx cannot start if it is configured for an opencloning container that isn't there
    USE_OPENCLONING=false elabdev_compose up -d --no-build --wait --wait-timeout 120 web
else
    elabdev_compose up -d --wait --wait-timeout 64
fi
