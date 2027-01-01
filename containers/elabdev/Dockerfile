# Dev image for eLabFTW
# we use the locally built elabimg
# but we can override it with elabftw/elabimg:edge for instance
ARG ELABIMG_BASE=elabimg
FROM ${ELABIMG_BASE}

# COREPACK/YARN
ENV COREPACK_HOME=/var/cache/elabftw/corepack
ENV COREPACK_ENABLE_DOWNLOAD_PROMPT=0
ENV YARN_CACHE_FOLDER=/var/cache/elabftw/yarn/cache \
    YARN_GLOBAL_FOLDER=/var/cache/elabftw/yarn/global \
    YARN_INSTALL_STATE_PATH=/var/cache/elabftw/yarn/install-state.gz \
    YARN_PNP_UNPLUGGED_FOLDER=/var/cache/elabftw/yarn/unplugged \
    YARN_VIRTUAL_FOLDER=/var/cache/elabftw/yarn/__virtual__

# npm is to install corepack (which enables yarn)
# php84-phar, unzip is for composer
# git is for composer-cache-from-git.sh, when GitHub zipballs can't be downloaded (see init.sh)
# php84-tokenizer is required by PHP-CS-Fixer and Psalm
# Behind a TLS-inspecting proxy, give its CA with: docker build --secret id=extra_ca,src=/path/to/ca.pem
# It is only trusted during this step and is not kept in the image.
RUN --mount=type=secret,id=extra_ca \
    if [ -s /run/secrets/extra_ca ]; then \
        cat /etc/ssl/certs/ca-certificates.crt /run/secrets/extra_ca > /tmp/ca-bundle.pem \
        && export SSL_CERT_FILE=/tmp/ca-bundle.pem NODE_EXTRA_CA_CERTS=/run/secrets/extra_ca; \
    fi \
    && apk add --no-cache \
    git \
    npm \
    php84-phar \
    php84-tokenizer \
    unzip \
    && mkdir -p "$COREPACK_HOME" \
    && npm install -g corepack@0.35.0 \
    && corepack enable \
    && rm -f /tmp/ca-bundle.pem

# COMPOSER
ENV COMPOSER_HOME=/var/cache/elabftw/composer
# https://github.com/composer/composer/releases/tag/2.11.0
COPY --from=composer@sha256:278dfc7bd35169965d03f87194816f43bf4e6b6ea61707c2114e52ad12fe24ce /usr/bin/composer /usr/local/bin/composer
