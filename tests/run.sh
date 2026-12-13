#!/usr/bin/env bash
#
# @author Nicolas CARPi <nico-git@deltablot.email>
# @copyright 2012 Nicolas CARPi
# @see https://www.elabftw.net Official website
# @license AGPL-3.0
# @package elabftw
#
# This script will spawn a temporary elabftw install, populate it with fake data and run the full test suite

# stop on failure
set -eu

# when the script stops (or is stopped), say goodbye
cleanup() {
    echo "Buh bye!"
}
trap cleanup EXIT

# make sure elabftw/elabimg:ci exists locally (elabtmp depends on it)
if ! docker image inspect elabftw/elabtmp:edge >/dev/null 2>&1; then
    docker build -t elabftw/elabtmp:edge --build-arg ELABIMG_TAG=edge -f containers/elabtmp/Dockerfile .
fi

# launch a fresh environment if needed
if [ -z "$(docker ps -q -f name=mysqltmp)" ]; then
    docker compose -f containers/mysqltmp/docker-compose.yml up -d --quiet-pull
    docker compose -f containers/elabtmp/docker-compose.yml up -d --quiet-pull
    # give some time for containers to start
    echo -n "Waiting for containers to start..."
    while [ "$(docker inspect -f {{.State.Health.Status}} elabtmp)" != "healthy" ]; do echo -n .; sleep 2; done; echo
fi

if [ "${SKIP_TWIGCS:-0}" -ne 1 ]; then
    echo "▶ Running twigcs. Use SKIP_TWIGCS=1 to disable."
    docker exec -it elabtmp yarn twigcs
fi

# populate the database
if [ "${SKIP_POPULATE:-0}" -ne 1 ]; then
    echo "▶ Running populate script. Use SKIP_POPULATE=1 to disable."
    docker exec -it elabtmp bin/init db:populate src/tools/populate-config.yml.dist -y --fast
fi
# RUN TESTS
# phpunit writes its cache, the coverage reports and the error_log (see phpunit.xml.dist) in there
docker exec -it elabtmp mkdir -p tests/_output
# coverage is opt-in because it slows down the run: use COVERAGE=1 to collect it
# coverage reports are written in tests/_output
COVERAGE_ARGS=()
if [ "${COVERAGE:-0}" = "1" ]; then
    echo "▶ Collecting code coverage."
    COVERAGE_ARGS=(--coverage-text --only-summary-for-coverage-text --coverage-html tests/_output/coverage --coverage-clover tests/_output/coverage.xml)
else
    echo "▶ Not collecting code coverage. Use COVERAGE=1 to enable."
fi
if [ "${1:-}" = "unit" ]; then
    # Remove "unit" from the list of arguments, we are going to allow multiple arguments (test files) so this one should be excluded from the list.
    shift
    # Run one or multiple specific tests if the path is specified.
    TEST_FILES=("$@")
    if [ ${#TEST_FILES[@]} -gt 0 ]; then
        echo "Running unit tests. Test file(s): ${TEST_FILES[*]}"
        # Loop through each test file and run it individually
        for TEST_FILE in "${TEST_FILES[@]}"; do
          echo "Running test: $TEST_FILE"
          # with several files, each run writes the coverage reports again: they are for the last file only
          docker exec -it elabtmp php vendor/bin/phpunit ${COVERAGE_ARGS[@]+"${COVERAGE_ARGS[@]}"} "$TEST_FILE"
        done
    else
        echo "Running all unit tests."
        # Run all tests if no file is specified
        docker exec -it elabtmp php vendor/bin/phpunit ${COVERAGE_ARGS[@]+"${COVERAGE_ARGS[@]}"}
    fi
# acceptance with cypress
elif [ "${1:-}" = "cy" ]; then
    if [ -z "$(docker images -q elab-cypress 2>/dev/null)" ]; then
        echo "Building fresh cypress image..."
        docker build -q -t elab-cypress -f containers/cypress/Dockerfile .
    fi
    if [ -z "$(docker container ls -aq -f name=^elab-cypress$)" ]; then
        echo "Launching fresh cypress container..."
        docker run --name elab-cypress -d elab-cypress
    elif [ -z "$(docker container ls -q -f name=^elab-cypress$)" ]; then
        echo "Starting existing cypress container..."
        docker start elab-cypress
    fi
    echo "Running cypress..."
    docker exec -it elab-cypress cypress run
    # copy the artifacts in cypress output folder
    docker cp elab-cypress:/home/node/tests/cypress/videos/. ./tests/cypress/videos
    docker cp elab-cypress:/home/node/tests/cypress/screenshots/. ./tests/cypress/screenshots
else
    # run unit tests (with coverage if COVERAGE=1)
    docker exec -it elabtmp php vendor/bin/phpunit ${COVERAGE_ARGS[@]+"${COVERAGE_ARGS[@]}"}
fi

# all tests succeeded, display a koala
cat << WALAEND


        .yyhyys/.                            -/++/:'
    -+ssydo+///ohh/                      '+yhyoo+osm'
 'ohs+////////////yh.                  .ydo//////+sysso:'
:do/////osyyyo/////om-                odo//////////////shs.
yhh+//ydo:--:+ydo///sm'             'hy//////+ooo+///////om:
-No//ms.''''''.:dy///N:             hs////shs+//+ohho////osm
hy//yd'''''''''.:No++Ns//+++++//::-+d////ds..'''''.-hd///oN+
No/:hs''''''''.-:dmdhysooooooooooosss+/:do-.''''''''.hh://do
ms//sd'''''''.:sdy+/////////////////////shs:.''''''''+N://sm
+m///ds.''''-+dy+/////////////////////////sdo-.''''''sm://sd
 od+//yh/.'.+mo/////////+//////////////////+ds-.''''+m+///do
  -yho//syyyNo///////////////////////////////m+-.-/hh+///hy'
    .+syssymy////////////////////////////////smyhhy+//+sdo'
       '..oN//////////+oooo+//////////////////Myooosyhyo.
          hy/+sydy///hyhddmmd/////ssdy+///////mdsso+:.'
          No/No/NNh:dhydddddmh:/:dy:dNm://////do
         'M+/ymNNmo/MhddddddmN///smmNmy://///+do
          ms//+++///NmmddddmmNo////++///////++m/
          od////////smNmmmmNmd/////////////++sm'
          'dy/////////ossssoo/////////////++sm:
           'yho////////oosso+///////////++ohh-
             /yho+////////////////////+oshhyy/'
             -yhyh++////:::::::///+osyhys+///sh/'
           'ohooh-'..----------::-:/:--////////yy-
          -hy/od-'''''.............''''-////////od+'
         :do/+m-''''''''.'''''''''''''''-/////////hs'
        :m+//m+''''''''..''''''''''''''''-/////////hy'
       -mo//sd'''''''''.-.'''''''''''''''.:///+s////ds
      'ds///m/''''''''''-...''''''''''''''.///:ho////N:
      /m///+N.''.'''''''...'''''''.'''''''':///+m////sd
      sh///om''...'''''''''''''''...'''''''-///:ms///+M'
      +my+/sd''..-.''''''''''''''..-.''''''.////dy+oydm
      hmNmmhm''''''''''''''''''''''..''''''.////hdhmNmN-
      -oydy/M.'''''''''''''''''''''''''''''-////do+dhs+
            do...'''''''''''''''''''''''''.:////N-
            /m/:--......'''''''''''''....-:////+N
             dy///:+++/:----------://+sys//////hs
             .Nysss+soshmosssssssso++Nhysysos+oN.
             ommNmmmdNsd+            mmmNdNmmmdy
             :hddmNmmd+:             ohddmNmmy.


WALAEND
