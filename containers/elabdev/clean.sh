#!/usr/bin/env bash
set -eu
source containers/elabdev/common.sh

elabdev_compose down
docker rmi elabftw-elabimg elabftw/elabdev:edge || true

sudo rm -rv -- "${HOME:?HOME must be set}/.local/share/elabdev"
rm -rv -- "${HOME:?HOME must be set}/.cache/elabdev"
