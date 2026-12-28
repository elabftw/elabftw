#!/usr/bin/env bash
# execute this from project's root
set -eu
source containers/elabdev/common.sh
elabdev_compose up -d --no-build --wait --wait-timeout 64
