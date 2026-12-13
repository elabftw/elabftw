#!/usr/bin/env bash
# run this script only once on a fresh dev env
# coding agents and restricted environments: use agent-setup.sh instead
set -eu
source containers/elabdev/common.sh

elabdev_make_dirs
elabdev_make_certs
elabdev_fix_ownership
elabdev_compose build
elabdev_compose up -d --wait --wait-timeout 64
docker exec elabftw yarn install
docker exec elabftw yarn buildall:dev
docker exec elabftw composer install
docker exec -t elabftw bin/init db:populate -y src/tools/populate-config.yml.dist
echo "−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−"
echo "elabftw dev instance running at: https://elab.localhost:3148"
echo "login with toto@yopmail.com and password: totototototo"
echo "phpmyadmin is running on http://localhost:8082"
echo "swagger is running on http://localhost:8085"
echo "−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−−"
