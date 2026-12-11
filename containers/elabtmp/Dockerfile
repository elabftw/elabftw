# syntax=docker/dockerfile:1.3
# Dockerfile for CI image
ARG ELABIMG_TAG=ci
FROM elabftw/elabdev:${ELABIMG_TAG}

# Install pcov for coverage: it only does line coverage, which is all we report, and is much faster than xdebug
# the package loads the extension, pcov.directory limits instrumentation to the code we report on
RUN apk add --update php84-pecl-pcov
RUN printf "pcov.enabled=1\npcov.directory=/elabftw/src\n" > /etc/php84/conf.d/50_pcov.ini
