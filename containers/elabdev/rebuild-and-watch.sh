#!/usr/bin/env bash
set -eu
source containers/elabdev/common.sh

elabdev_compose build
elabdev_compose up -d --wait --wait-timeout 64
docker exec elabftw yarn install
docker exec elabftw composer install
docker exec -t elabftw yarn watchjs
