#!/usr/bin/env bash
# run this script only once on a fresh dev env
# ELABIMG_BASE=elabftw/elabimg:edge: use the published elabimg instead of building it from source (quicker)
set -eu
source containers/elabdev/common.sh

elabdev_make_dirs
elabdev_make_certs
elabdev_build
elabdev_compose up -d --no-build --wait --wait-timeout 64
elabdev_exec_net yarn install
docker exec elabftw yarn buildall:dev
# where GitHub zipballs can't be downloaded (e.g. a sandbox that only allows git), fill Composer's cache with git
elabdev_exec_net composer install --no-interaction || {
    elabdev_exec_net containers/elabdev/composer-cache-from-git.sh
    elabdev_exec_net composer install --no-interaction
}
docker exec -t elabftw bin/init db:populate -y src/tools/populate-config.yml.dist
echo "−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−"
echo "elabftw dev instance running at: https://elab.localhost:3148"
echo "login with toto@yopmail.com and password: totototototo"
echo "phpmyadmin is running on http://localhost:8082"
echo "swagger is running on http://localhost:8085"
echo "−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−"
